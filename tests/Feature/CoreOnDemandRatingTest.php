<?php

namespace Tests\Feature;

use App\Models\AuthorChannel;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CoreOnDemandRatingTest extends TestCase
{
    private const URL = '/api/private/core/on-demand/channels/ezwaytv/rating';

    private AuthorChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Config::set('services.core_private_api.token', 'test-core-token');
        Config::set('services.core_private_api.secret', '');
        Config::set('vod.enabled', false);
        $this->createSchema();
        $this->channel = AuthorChannel::create(['user_id' => $this->user(['network_user_id' => 1])->id, 'name' => 'eZWay TV', 'username' => 'ezwaytv', 'is_active' => true]);
    }

    public function test_core_token_is_required(): void
    {
        $this->json('POST', self::URL, ['core_user_id' => 5, 'rating' => 5])->assertUnauthorized();
        $this->json('GET', self::URL)->assertUnauthorized();
        $this->assertSame(0, DB::table('author_channel_ratings')->count());
    }

    public function test_rate_change_and_remove_by_username_or_id(): void
    {
        $user = $this->user(['network_user_id' => 5]);
        $this->core('POST', ['core_user_id' => 5, 'rating' => 4])->assertOk()->assertExactJson([
            'status' => true,
            'data' => ['average' => 4, 'count' => 1, 'user_rating' => 4, 'channel_id' => $this->channel->id, 'can_rate' => true, 'is_owner' => false],
            'message' => 'Thanks for rating this channel.',
        ]);
        $this->core('POST', ['core_user_id' => 5, 'rating' => 2], "/api/private/core/on-demand/channels/{$this->channel->id}/rating")
            ->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.user_rating', 2);
        $this->assertDatabaseHas('author_channel_ratings', ['user_id' => $user->id, 'rating' => 2]);
        $this->core('GET', ['core_user_id' => 5])->assertOk()->assertJsonPath('data.user_rating', 2);
        $this->core('DELETE', ['core_user_id' => 5])->assertOk()->assertJsonPath('data.user_rating', null)
            ->assertJsonPath('data.count', 0)->assertJsonPath('data.average', null);
    }

    public function test_same_person_shares_one_rating_across_sites(): void
    {
        $user = $this->user(['email' => 'same@example.test', 'connect_user_id' => 77]);
        DB::table('author_channel_ratings')->insert(['author_channel_id' => $this->channel->id, 'user_id' => $user->id, 'rating' => 5]);
        $this->core('GET', ['connect_user_id' => 77])->assertJsonPath('data.user_rating', 5);
        $this->core('POST', ['core_user_id' => 77, 'connect_user_id' => 77, 'email' => 'SAME@example.test', 'rating' => 3])->assertOk()->assertJsonPath('data.count', 1);
        $this->assertNull($user->refresh()->network_user_id);
    }

    public function test_reading_never_creates_an_account_but_first_rating_does(): void
    {
        $before = User::count();
        $viewer = ['core_user_id' => 60, 'connect_user_id' => 60, 'email' => 'new@example.test', 'first_name' => 'New'];
        $this->core('GET', $viewer)->assertOk()->assertJsonPath('data.can_rate', true)->assertJsonPath('data.user_rating', null);
        $this->core('DELETE', $viewer)->assertOk();
        $this->core('GET')->assertOk()->assertJsonPath('data.can_rate', false);
        $this->assertSame($before, User::count());
        $this->core('POST', ['core_user_id' => 50, 'rating' => 5])->assertUnprocessable()->assertJsonStructure(['errors' => ['email']]);
        $this->core('POST', $viewer + ['rating' => 5])->assertOk();
        $this->core('POST', $viewer + ['rating' => 4])->assertOk()->assertJsonPath('data.count', 1);
        $this->assertSame($before + 1, User::count());
        $this->assertDatabaseHas('users', ['email' => 'new@example.test', 'network_user_id' => null, 'connect_user_id' => 60]);
    }

    public function test_owner_cannot_rate(): void
    {
        $this->core('GET', ['core_user_id' => 1])->assertJsonPath('data.is_owner', true)->assertJsonPath('data.can_rate', false);
        $this->core('POST', ['core_user_id' => 1, 'rating' => 5])->assertForbidden()->assertExactJson(['status' => false, 'message' => 'You cannot rate your own channel.']);
    }

    public function test_banned_disabled_and_deleted_accounts_stay_blocked(): void
    {
        $banned = $this->user(['network_user_id' => 11, 'is_banned' => 1]);
        $disabled = $this->user(['network_user_id' => 12, 'status' => 0]);
        $deleted = $this->user(['network_user_id' => 13]);
        $deleted->deleteQuietly();
        foreach ([11, 12, 13] as $id) {
            $this->core('GET', ['core_user_id' => $id])->assertJsonPath('data.can_rate', false);
            $this->core('POST', ['core_user_id' => $id, 'rating' => 1])->assertForbidden();
        }
        $this->assertSame(1, (int) $banned->refresh()->is_banned);
        $this->assertSame(0, (int) $disabled->refresh()->status);
        $this->assertSoftDeleted('users', ['id' => $deleted->id]);
        $this->assertSame(0, DB::table('author_channel_ratings')->count());
    }

    public function test_email_linked_to_someone_else_is_refused(): void
    {
        $this->user(['network_user_id' => 20, 'email' => 'taken@example.test']);
        $viewer = ['core_user_id' => 21, 'email' => 'taken@example.test'];
        $this->core('GET', $viewer)->assertOk()->assertJsonPath('data.can_rate', false);
        $this->core('POST', $viewer + ['rating' => 1])->assertStatus(409);
    }

    public function test_legacy_link_needs_review_until_connect_id_is_corrected(): void
    {
        $user = $this->user(['email' => 'member@example.test', 'network_user_id' => 10705, 'connect_user_id' => 10705]);
        $viewer = ['core_user_id' => 2536, 'connect_user_id' => 2536, 'legacy_network_user_id' => 10705, 'email' => ' MEMBER@example.test '];
        DB::table('author_channel_ratings')->insert(['author_channel_id' => $this->channel->id, 'user_id' => $user->id, 'rating' => 4]);

        $this->core('GET', $viewer)->assertOk()->assertJsonPath('data.can_rate', false)->assertJsonPath('data.user_rating', null);
        $this->core('POST', $viewer + ['rating' => 5])->assertStatus(409);
        $this->core('DELETE', $viewer)->assertStatus(409);
        $this->assertSame(4, (int) DB::table('author_channel_ratings')->where('user_id', $user->id)->value('rating'));

        $user->forceFill(['connect_user_id' => 2536])->saveQuietly();
        $this->core('GET', $viewer)->assertOk()->assertJsonPath('data.can_rate', true)->assertJsonPath('data.user_rating', 4);
        $this->core('POST', $viewer + ['rating' => 5])->assertOk()->assertJsonPath('data.user_rating', 5);
        $this->core('DELETE', $viewer)->assertOk()->assertJsonPath('data.user_rating', null);
        $this->assertSame(10705, (int) $user->refresh()->network_user_id);
    }

    public function test_general_sync_keeps_corrected_legacy_network_link(): void
    {
        $member = $this->user(['email' => 'member@example.test', 'network_user_id' => 10705, 'connect_user_id' => 2536]);
        $other = $this->user(['email' => 'other@example.test', 'network_user_id' => 2536, 'connect_user_id' => 9999]);

        $resolved = app(\App\Services\CoreTvAccessService::class)->syncUser([
            'core_user_id' => 2536,
            'connect_user_id' => 2536,
            'email' => 'member@example.test',
        ]);

        $this->assertSame($member->id, $resolved->id);
        $this->assertSame(10705, (int) $member->refresh()->network_user_id);
        $this->assertSame(2536, (int) $other->refresh()->network_user_id);
    }

    public function test_connect_id_collision_or_email_disagreement_never_uses_wrong_account(): void
    {
        $wrong = $this->user(['connect_user_id' => 2536, 'email' => 'other@example.test']);
        $right = $this->user(['connect_user_id' => 10705, 'network_user_id' => 10705, 'email' => 'member@example.test']);
        $viewer = ['core_user_id' => 2536, 'connect_user_id' => 2536, 'email' => 'member@example.test'];
        DB::table('author_channel_ratings')->insert(['author_channel_id' => $this->channel->id, 'user_id' => $right->id, 'rating' => 4]);

        $this->core('GET', $viewer)->assertOk()->assertJsonPath('data.user_rating', null)->assertJsonPath('data.can_rate', false);
        $this->core('POST', $viewer + ['rating' => 5])->assertStatus(409);
        $this->core('DELETE', $viewer)->assertStatus(409);
        $this->assertDatabaseMissing('author_channel_ratings', ['user_id' => $wrong->id]);
        $this->assertDatabaseHas('author_channel_ratings', ['user_id' => $right->id, 'rating' => 4]);
    }

    public function test_validation_and_hidden_channels(): void
    {
        foreach ([null, 0, 6, 2.5, 'x'] as $bad) {
            $this->core('POST', ['core_user_id' => 5, 'rating' => $bad])->assertUnprocessable()->assertJsonValidationErrors('rating');
        }
        $this->core('POST', ['rating' => 5])->assertUnprocessable()->assertJsonValidationErrors('core_user_id');
        $this->core('GET', [], '/api/private/core/on-demand/channels/nope/rating')->assertNotFound()->assertExactJson(['status' => false, 'message' => 'Channel not found.']);

        Schema::create('vod_channel_entitlements', function (Blueprint $t) {
            $t->unsignedBigInteger('channel_id');
            $t->string('status');
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('paid_until')->nullable();
        });
        DB::table('vod_channel_entitlements')->insert(['channel_id' => $this->channel->id, 'status' => 'expired']);
        $this->core('GET')->assertNotFound();
        $this->core('POST', ['core_user_id' => 5, 'rating' => 5])->assertNotFound();
        DB::table('vod_channel_entitlements')->delete();
        $this->core('GET')->assertOk();
        $this->channel->update(['is_active' => false]);
        $this->core('GET')->assertNotFound();
    }

    public function test_write_limit_is_per_viewer(): void
    {
        $this->user(['network_user_id' => 30]);
        $this->user(['network_user_id' => 31]);
        for ($i = 0; $i < 30; $i++) {
            $this->core('POST', ['core_user_id' => 30, 'rating' => 5])->assertOk();
        }
        $this->core('POST', ['core_user_id' => 30, 'rating' => 5])->assertStatus(429)->assertHeader('Retry-After');
        $this->core('POST', ['core_user_id' => 31, 'rating' => 5])->assertOk();
    }

    public function test_reads_are_not_limited_to_100_per_minute_for_core(): void
    {
        for ($i = 0; $i < 105; $i++) {
            $last = $this->core('GET');
        }
        $last->assertOk();
    }

    public function test_existing_app_endpoint_keeps_its_contract(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum')->postJson('/api/v3/ondemand/ezwaytv/rating', ['rating' => 4])->assertOk()->assertExactJson([
            'status' => true,
            'data' => ['average' => 4, 'count' => 1, 'user_rating' => 4, 'channel_id' => $this->channel->id, 'can_rate' => true, 'is_owner' => false],
            'message' => 'Thanks for rating this channel.',
        ]);
        $this->getJson('/api/v3/ondemand/ezwaytv/rating')->assertOk()->assertJsonPath('data.user_rating', 4);
        $this->deleteJson('/api/v3/ondemand/ezwaytv/rating')->assertOk()->assertJsonPath('data.user_rating', null);
        $this->core('GET')->assertJsonPath('data.count', 0);
    }

    private function core(string $method, array $data = [], string $url = self::URL)
    {
        return $this->withToken('test-core-token')->json($method, $url, $data);
    }

    private function user(array $attributes = []): User
    {
        $user = new User;
        $user->forceFill(($attributes + ['connect_user_id' => $attributes['network_user_id'] ?? null]) + ['email' => uniqid('u', true).'@example.test', 'password' => 'x', 'status' => 1, 'is_banned' => 0, 'user_type' => 'user'])->saveQuietly();

        return $user;
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('network_user_id')->nullable();
            $t->unsignedBigInteger('connect_user_id')->nullable()->unique();
            $t->boolean('is_network_user')->default(false);
            foreach (['username', 'first_name', 'last_name', 'mobile', 'login_type', 'user_type', 'remember_token'] as $column) {
                $t->string($column)->nullable();
            }
            $t->string('email')->unique();
            $t->string('password');
            $t->timestamp('email_verified_at')->nullable();
            $t->tinyInteger('is_banned')->default(0);
            $t->tinyInteger('is_subscribe')->default(0);
            $t->tinyInteger('status')->default(1);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('author_channels', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name');
            $t->string('username')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });
        (require database_path('migrations/2026_12_23_000001_create_author_channel_ratings_table.php'))->up();
    }
}

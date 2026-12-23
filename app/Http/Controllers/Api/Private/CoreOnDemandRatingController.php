<?php

namespace App\Http\Controllers\Api\Private;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AuthorChannel;
use App\Models\AuthorChannelRating;
use App\Services\CoreTvAccessService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Channel ratings for users of other eZWay sites (e.g. eZWay Connect), relayed by Core.
 * Same responses as /api/v3/ondemand/{username}/rating; the viewer is named by Core
 * instead of a TV login. {channel} is the channel's username or numeric ID.
 */
class CoreOnDemandRatingController extends Controller
{
    private const WRITES_PER_MINUTE = 30;

    public function __construct(private CoreTvAccessService $access) {}

    public function show(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate($this->viewerRules(false));
        $model = $this->findChannel($channel);
        $conflict = false;
        try {
            $user = $this->access->findViewer($data);
        } catch (HttpResponseException) {
            // Mismatched account link: still show the public numbers, but don't offer rating.
            $user = null;
            $conflict = true;
        }
        $active = $user && $this->access->viewerIsActive($user);
        $payload = AuthorChannelRating::payloadFor($model, $active ? $user->id : null);

        if (! $active) {
            // A known Core/Connect user without a TV account gets one on their first rating.
            $payload['can_rate'] = ! $conflict && ! $user && ! empty($data['email'])
                && (isset($data['core_user_id']) || isset($data['connect_user_id']));
        }

        return ApiResponse::success($payload, 'Channel rating');
    }

    public function store(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate($this->viewerRules(true) + [
            'rating' => ['required', 'integer', 'min:'.AuthorChannelRating::MIN, 'max:'.AuthorChannelRating::MAX],
        ]);
        $this->limitWrites($data);
        $model = $this->findChannel($channel);
        $this->ensureRatingsAvailable();

        $user = $this->access->findOrCreateViewer($data);
        abort_unless($this->access->viewerIsActive($user), ApiResponse::error('This TV account is not active.', 403));
        abort_if((int) $model->user_id === (int) $user->id, ApiResponse::error('You cannot rate your own channel.', 403));

        AuthorChannelRating::updateOrCreate(
            ['author_channel_id' => $model->id, 'user_id' => $user->id],
            ['rating' => (int) $data['rating']],
        );

        return ApiResponse::success(AuthorChannelRating::payloadFor($model, $user->id), 'Thanks for rating this channel.');
    }

    public function destroy(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate($this->viewerRules(true));
        $this->limitWrites($data);
        $model = $this->findChannel($channel);
        $this->ensureRatingsAvailable();

        $user = $this->access->findViewer($data);
        if ($user) {
            abort_unless($this->access->viewerIsActive($user), ApiResponse::error('This TV account is not active.', 403));
            AuthorChannelRating::where('author_channel_id', $model->id)->where('user_id', $user->id)->delete();
        }

        $payload = AuthorChannelRating::payloadFor($model, $user?->id);
        $payload['can_rate'] = $user ? $payload['can_rate'] : true;

        return ApiResponse::success($payload, 'Your rating was removed.');
    }

    private function viewerRules(bool $required): array
    {
        $presence = $required ? 'required_without' : 'nullable';

        return [
            'core_user_id' => [$required ? $presence.':connect_user_id' : $presence, 'integer', 'min:1'],
            'connect_user_id' => [$required ? $presence.':core_user_id' : $presence, 'integer', 'min:1'],
            'legacy_network_user_id' => ['nullable', 'integer', 'min:1'],
            'email' => ['nullable', 'email', 'max:191'],
            'username' => ['nullable', 'string', 'max:190'],
            'first_name' => ['nullable', 'string', 'max:190'],
            'last_name' => ['nullable', 'string', 'max:190'],
        ];
    }

    private function findChannel(string $channel): AuthorChannel
    {
        // Private routes skip the automatic public-visibility scope, so apply it here.
        $query = fn () => AuthorChannel::query()->where('is_active', 1)->publiclyVisible();

        $model = $query()->where('username', $channel)->first()
            ?? (ctype_digit($channel) ? $query()->whereKey((int) $channel)->first() : null);
        abort_unless((bool) $model, ApiResponse::error('Channel not found.', 404));

        return $model;
    }

    private function ensureRatingsAvailable(): void
    {
        abort_unless(AuthorChannelRating::tableReady(), ApiResponse::error('Channel ratings are not available yet.', 503));
    }

    /** All relayed traffic shares Core's IP, so count writes per viewer rather than per IP. */
    private function limitWrites(array $data): void
    {
        $key = 'core-channel-rating:'.(isset($data['core_user_id'])
            ? 'core:'.(int) $data['core_user_id']
            : 'connect:'.(int) $data['connect_user_id']);

        if (RateLimiter::tooManyAttempts($key, self::WRITES_PER_MINUTE)) {
            abort(ApiResponse::error('Too Many Attempts.', 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key)));
        }

        RateLimiter::hit($key, 60);
    }
}

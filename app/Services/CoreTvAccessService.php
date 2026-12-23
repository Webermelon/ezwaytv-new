<?php

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Illuminate\Support\Facades\Log;

class CoreTvAccessService
{
    public function syncUser(array $data, Request $request = null): User
    {
        $coreUserId = (int) ($data['core_user_id'] ?? 0);
        $connectUserId = (int) ($data['connect_user_id'] ?? 0);
        
        $username = trim((string) ($data['username'] ?? ''));
        
        // A verified Connect link takes priority over an old Network-number collision.
        $user = $connectUserId > 0
            ? User::withTrashed()->where('connect_user_id', $connectUserId)->first()
            : null;
        $user ??= User::withTrashed()->where('network_user_id', $coreUserId)->first();

        $email = strtolower(trim((string) ($user?->email ?? $data['email'] ?? $request?->input('email') ?? '')));

        if (! $user && $email !== '') {
            $user = User::withTrashed()
                        ->where('email', $email)
                        ->first();
        }

        $values = [
            'network_user_id' => $coreUserId ?: null,
            'is_network_user' => $coreUserId > 0 ? 1 : 0,
            'first_name' => (string) ($data['first_name'] ?? $user?->first_name ?? ''),
            'last_name' => (string) ($data['last_name'] ?? $user?->last_name ?? ''),
            'username' => $username !== '' ? $username : ($user?->username ?? ('network_'.$coreUserId)),
            'mobile' => (string) ($data['phone'] ?? $user?->mobile ?? ''),
            'status' => 1,
            'email' => $email,
            'user_type' => $user?->user_type ?? 'user',
            'login_type' => $user?->login_type ?? 'otp',
            'email_verified_at' => $user?->email_verified_at ?? now(),
        ];

        if ($connectUserId > 0) {
            $values['connect_user_id'] = $connectUserId;
        }
        // Do not erase an established legacy Network link after its Connect ID is corrected.
        if ($user && $user->network_user_id) {
            $values['network_user_id'] = $user->network_user_id;
            $values['is_network_user'] = $user->is_network_user;
        }

        if ($user) {
            if ($user->trashed()) {
                $user->restore();
            }

            $user->forceFill($values)->save();
            return $user->refresh();
        }


        $values['password'] = Hash::make(Str::password(32));
        return User::query()->create($values);
    }

    /** Resolve a Core member by Connect ID. Email and a separately named legacy ID detect conflicts. */
    public function findViewer(array $data): ?User
    {
        $coreId = (int) ($data['core_user_id'] ?? 0);
        $connectId = (int) ($data['connect_user_id'] ?? 0);
        $legacyId = (int) ($data['legacy_network_user_id'] ?? 0);
        $email = strtolower(trim((string) ($data['email'] ?? '')));

        if ($coreId && $connectId && $coreId !== $connectId) {
            $this->viewerConflict($data, 'connect_ids_disagree');
        }
        $connectId = $connectId ?: $coreId;

        $byConnect = $connectId ? User::withTrashed()->where('connect_user_id', $connectId)->get() : collect();
        $byLegacy = $legacyId ? User::withTrashed()->where('network_user_id', $legacyId)->get() : collect();
        $byEmail = $email !== '' ? User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->get() : collect();
        $candidates = $byConnect->concat($byLegacy)->concat($byEmail)->unique('id');

        if ($byConnect->count() > 1 || $byLegacy->count() > 1 || $byEmail->count() > 1 || $candidates->count() > 1) {
            $this->viewerConflict($data, 'multiple_tv_accounts');
        }

        $user = $candidates->first();
        if (! $user) {
            return null;
        }

        // An email match alone cannot establish ownership. An old Network ID is
        // corroborating evidence, never a substitute for the current Connect link.
        if (! $connectId || $byConnect->isEmpty()
            || ($email !== '' && $byEmail->isEmpty())
            || ($legacyId && $byLegacy->isEmpty())) {
            $this->viewerConflict($data, 'unverified_tv_link');
        }

        return $user;
    }

    private function viewerConflict(array $data, string $reason): never
    {
        Log::warning('Core TV rating viewer identity conflict', [
            'reason' => $reason,
            'core_user_id' => $data['core_user_id'] ?? null,
            'connect_user_id' => $data['connect_user_id'] ?? null,
            'legacy_network_user_id' => $data['legacy_network_user_id'] ?? null,
        ]);
        abort(ApiResponse::error('TV account identity needs review.', 409));
    }

    /** Create only a genuinely new viewer; never use broad account sync for rating writes. */
    public function findOrCreateViewer(array $data): User
    {
        $user = $this->findViewer($data);
        if ($user) {
            return $user;
        }

        $connectId = (int) ($data['connect_user_id'] ?? $data['core_user_id'] ?? 0);
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        abort_if(! $connectId || $email === '', ApiResponse::error(
            'A Connect ID and email are required to create a TV account.', 422, ['email' => ['The email field is required.']]
        ));

        try {
            $user = new User;
            $user->forceFill([
                'connect_user_id' => $connectId,
                'email' => $email,
                'username' => 'connect_'.$connectId,
                'first_name' => (string) ($data['first_name'] ?? ''),
                'last_name' => (string) ($data['last_name'] ?? ''),
                'password' => Hash::make(Str::password(32)),
                'status' => 1,
                'is_banned' => 0,
                'user_type' => 'user',
                'login_type' => 'otp',
                'email_verified_at' => now(),
            ])->save();

            return $user;
        } catch (UniqueConstraintViolationException $exception) {
            // A parallel request may have created this same viewer.
            return $this->findViewer($data) ?? throw $exception;
        }
    }

    public function viewerIsActive(User $user): bool
    {
        return ! $user->trashed() && (int) $user->status === 1 && (int) $user->is_banned === 0;
    }

    public function activate(array $data): array
    {
        $tvPlanId = $this->tvPlanId($data);
        $plan = Plan::query()->where('id', $tvPlanId)->firstOrFail();
        $user = $this->syncUser($data);
        $now = now();
        $startsAt = $this->date($data['starts_at'] ?? null) ?: $now;
        $endsAt = $this->date($data['ends_at'] ?? null);
        $providerSubscriptionId = (string) ($data['core_subscription_id'] ?? '');

        Subscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('plan_id', '!=', $plan->id)
            ->update(['status' => 'inactive', 'end_date' => $now, 'updated_at' => $now]);

        $subscription = Subscription::query()
            ->where('user_id', $user->id)
            ->where('payment_id', $providerSubscriptionId)
            ->latest('id')
            ->first();

        if (! $subscription) {
            $subscription = new Subscription();
            $subscription->user_id = $user->id;
            $subscription->payment_id = $providerSubscriptionId !== '' ? $providerSubscriptionId : null;
        }

        $subscription->fill([
            'plan_id' => $plan->id,
            'start_date' => $startsAt,
            'end_date' => $endsAt,
            'status' => 'active',
            'is_manual' => 0,
            'amount' => (float) ($data['amount'] ?? $plan->total_price ?? $plan->price ?? 0),
            'discount_percentage' => (float) ($plan->discount_percentage ?? 0),
            'tax_amount' => (float) ($data['tax_amount'] ?? 0),
            'total_amount' => (float) ($data['total_amount'] ?? $data['amount'] ?? $plan->total_price ?? $plan->price ?? 0),
            'name' => (string) $plan->name,
            'identifier' => (string) $plan->identifier,
            'type' => (string) ($plan->duration ?? 'month'),
            'duration' => (int) ($plan->duration_value ?? 1),
            'level' => (int) ($plan->level ?? 0),
            'plan_type' => $plan->relationLoaded('planLimitation') ? $plan->planLimitation->toJson() : null,
        ])->save();

        Subscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('id', '!=', $subscription->id)
            ->update(['status' => 'inactive', 'updated_at' => now()]);

        $user->forceFill(['is_subscribe' => 1])->save();

        return [
            'tv_user_id' => (int) $user->id,
            'network_user_id' => (int) $user->network_user_id,
            'tv_subscription_id' => (int) $subscription->id,
            'tv_plan_id' => (int) $plan->id,
            'status' => (string) $subscription->status,
            'ends_at' => $subscription->end_date,
        ];
    }

    public function cancel(array $data): array
    {
        $tvPlanId = $this->tvPlanId($data);
        $user = $this->findUser($data);
        $cancelledAt = $this->date($data['cancelled_at'] ?? null) ?: now();

        if (! $user) {
            return ['tv_user_id' => null, 'tv_plan_id' => $tvPlanId, 'status' => 'not_found'];
        }

        $query = Subscription::query()
            ->where('user_id', $user->id)
            ->where('plan_id', $tvPlanId)
            ->where('status', 'active');

        if (! empty($data['core_subscription_id'])) {
            $query->where('payment_id', (string) $data['core_subscription_id']);
        }

        $updated = $query->update([
            'status' => 'cancelled',
            'end_date' => $cancelledAt,
            'updated_at' => now(),
        ]);

        $hasActiveSubscription = Subscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>', now()))
            ->exists();

        if (! $hasActiveSubscription) {
            $user->forceFill(['is_subscribe' => 0])->save();
        }

        return [
            'tv_user_id' => (int) $user->id,
            'tv_plan_id' => $tvPlanId,
            'status' => $updated > 0 ? 'cancelled' : 'not_active',
        ];
    }

    public function status(array $data): array
    {
        $tvPlanId = $this->tvPlanId($data);
        $user = $this->findUser($data);

        if (! $user) {
            return ['has_access' => false, 'tv_user_id' => null, 'tv_plan_id' => $tvPlanId, 'status' => 'not_found'];
        }

        $subscription = Subscription::query()
            ->where('user_id', $user->id)
            ->where('plan_id', $tvPlanId)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>', now()))
            ->latest('id')
            ->first();

        return [
            'has_access' => (bool) $subscription,
            'tv_user_id' => (int) $user->id,
            'tv_plan_id' => $tvPlanId,
            'status' => $subscription?->status ?? 'inactive',
            'ends_at' => $subscription?->end_date,
        ];
    }

    private function findUser(array $data): ?User
    {
        $coreUserId = (int) ($data['core_user_id'] ?? 0);
        if ($coreUserId > 0) {
            $user = User::query()->where('network_user_id', $coreUserId)->first();
            if ($user) {
                return $user;
            }
        }

        $email = trim((string) ($data['email'] ?? ''));
        return $email !== '' ? User::query()->where('email', $email)->first() : null;
    }

    private function tvPlanId(array $data): int
    {
        if (! empty($data['tv_plan_id'])) {
            return (int) $data['tv_plan_id'];
        }

        if (preg_match('/access\.premium\.(\d+)/', (string) ($data['capability'] ?? ''), $match)) {
            return (int) $match[1];
        }

        abort(422, 'TV plan id could not be resolved.');
    }

    private function date(?string $date): ?string
    {
        return $date ? CarbonImmutable::parse($date)->toDateTimeString() : null;
    }
}

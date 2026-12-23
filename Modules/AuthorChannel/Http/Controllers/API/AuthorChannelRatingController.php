<?php

namespace Modules\AuthorChannel\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AuthorChannel;
use App\Models\AuthorChannelRating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Viewer ratings (1–5 stars) for On Demand channels.
 * One rating per user per channel; re-submitting updates it.
 */
class AuthorChannelRatingController extends Controller
{
    /**
     * GET — live summary plus the signed-in user's own rating (if any).
     */
    public function show(Request $request, string $username)
    {
        $channel = $this->findChannel($username);
        if (! $channel) {
            return ApiResponse::error('Channel not found.', 404);
        }

        // Public route: honour a session login or an optional Bearer token.
        $user = Auth::user() ?? $request->user('sanctum');

        return ApiResponse::success($this->payload($channel, $user?->id), 'Channel rating');
    }

    /**
     * POST { rating: 1-5 } — create or update the user's rating.
     */
    public function store(Request $request, string $username)
    {
        $channel = $this->findChannel($username);
        if (! $channel) {
            return ApiResponse::error('Channel not found.', 404);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:'.AuthorChannelRating::MIN.'|max:'.AuthorChannelRating::MAX,
        ]);

        if (! AuthorChannelRating::tableReady()) {
            return ApiResponse::error('Channel ratings are not available yet.', 503);
        }

        $user = $request->user();

        if ((int) $channel->user_id === (int) $user->id) {
            return ApiResponse::error('You cannot rate your own channel.', 403);
        }

        AuthorChannelRating::updateOrCreate(
            ['author_channel_id' => $channel->id, 'user_id' => $user->id],
            ['rating' => (int) $validated['rating']],
        );

        return ApiResponse::success($this->payload($channel, $user->id), 'Thanks for rating this channel.');
    }

    /**
     * DELETE — remove the user's rating.
     */
    public function destroy(Request $request, string $username)
    {
        $channel = $this->findChannel($username);
        if (! $channel) {
            return ApiResponse::error('Channel not found.', 404);
        }

        if (! AuthorChannelRating::tableReady()) {
            return ApiResponse::error('Channel ratings are not available yet.', 503);
        }

        $user = $request->user();

        AuthorChannelRating::where('author_channel_id', $channel->id)
            ->where('user_id', $user->id)
            ->delete();

        return ApiResponse::success($this->payload($channel, $user->id), 'Your rating was removed.');
    }

    private function findChannel(string $username): ?AuthorChannel
    {
        return AuthorChannel::where('username', $username)->where('is_active', 1)->first();
    }

    private function payload(AuthorChannel $channel, ?int $userId): array
    {
        $summary = AuthorChannelRating::summaryFor($channel->id, $userId);

        return $summary + [
            'channel_id' => $channel->id,
            'can_rate' => $userId !== null && (int) $channel->user_id !== $userId,
            'is_owner' => $userId !== null && (int) $channel->user_id === $userId,
        ];
    }
}

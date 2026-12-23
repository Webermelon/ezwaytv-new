<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuthorChannelRating extends Model
{
    public const MIN = 1;
    public const MAX = 5;

    protected $table = 'author_channel_ratings';

    protected $fillable = ['author_channel_id', 'user_id', 'rating'];

    protected $casts = ['rating' => 'integer'];

    /**
     * True once the ratings migration has run (cached so it costs one lookup per hour).
     */
    public static function tableReady(): bool
    {
        static $ready = false;

        if ($ready || \Illuminate\Support\Facades\Cache::get('author_channel_ratings:table_ready')) {
            return $ready = true;
        }

        // Only a positive result is cached, so ratings switch on as soon as the migration runs.
        if (\Illuminate\Support\Facades\Schema::hasTable('author_channel_ratings')) {
            \Illuminate\Support\Facades\Cache::forever('author_channel_ratings:table_ready', true);

            return $ready = true;
        }

        return false;
    }

    public function channel()
    {
        return $this->belongsTo(AuthorChannel::class, 'author_channel_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Live average/count for one channel, plus the given user's own rating.
     */
    public static function summaryFor(int $channelId, ?int $userId = null): array
    {
        if (! static::tableReady()) {
            return ['average' => null, 'count' => 0, 'user_rating' => null];
        }

        $row = static::where('author_channel_id', $channelId)
            ->selectRaw('COUNT(*) as total, AVG(rating) as average')
            ->first();

        $count = (int) ($row->total ?? 0);

        return [
            'average' => $count > 0 ? round((float) $row->average, 1) : null,
            'count' => $count,
            'user_rating' => $userId
                ? static::where('author_channel_id', $channelId)->where('user_id', $userId)->value('rating')
                : null,
        ];
    }

    /** Rating response shared by the website, app and Core endpoints. */
    public static function payloadFor(AuthorChannel $channel, ?int $userId = null): array
    {
        $isOwner = $userId !== null && (int) $channel->user_id === $userId;

        return static::summaryFor($channel->id, $userId) + [
            'channel_id' => $channel->id,
            'can_rate' => $userId !== null && ! $isOwner,
            'is_owner' => $isOwner,
        ];
    }
}

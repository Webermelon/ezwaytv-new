<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Subscriptions\Models\Plan;

class AuthorChannel extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::addGlobalScope('vod_public_visibility', function ($query) {
            if (\App\Services\VodPublicVisibility::publicRequest()) {
                $query->publiclyVisible();
            }
        });
    }

    public function scopePubliclyVisible($query)
    {
        \App\Services\VodPublicVisibility::channels($query);
        return $query;
    }

    protected $fillable = [
        'user_id',
        'name',
        'username',
        'description',
        'avatar',
        'banner',
        'is_active',
        'access',
        'plan_id',
        'movies_enabled',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'movies_enabled' => 'boolean',
    ];

    /**
     * Use username as the route key so /on-demand/{username} works.
     */
    public function getRouteKeyName(): string
    {
        return 'username';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Auto-generate a unique username from the channel name.
     */
    public static function generateUsername(string $name, ?int $excludeId = null): string
    {
        $base = preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
        $base = trim($base, '-') ?: 'channel';
        $slug = $base;
        $i = 2;
        while (static::where('username', $slug)->when($excludeId, fn($q) => $q->where('id', '!=', $excludeId))->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    public function ratings()
    {
        return $this->hasMany(AuthorChannelRating::class, 'author_channel_id');
    }

    public function videos()
    {
        // Video model lives in the Video module
        return $this->belongsToMany(\Modules\Video\Models\Video::class, 'author_channel_video', 'author_channel_id', 'video_id')->withTimestamps();
    }

    public function movies()
    {
        return $this->belongsToMany(\Modules\Entertainment\Models\Entertainment::class, 'author_channel_entertainment', 'author_channel_id', 'entertainment_id')->withTimestamps();
    }

    public function playlists()
    {
        return $this->hasMany(AuthorChannelPlaylist::class, 'author_channel_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }
}

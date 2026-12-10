<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\LiveTV\Models\LiveTvChannel;
use Modules\Statistics\Models\StatSetting;

/**
 * Compact live TV schedules for TV apps (Roku).
 *
 * GET /api/tv/guide                 -> every active channel
 * GET /api/tv/guide?channel_id=37   -> one channel
 * Optional `until` (unix seconds) limits programs to those starting before it
 * (the TV passes the end of "tomorrow" in its own time zone). Default now+36h, max now+72h.
 *
 * Programs are the current one onward, with start/end as unix seconds and
 * titles cleaned the same way the website cleans them.
 */
class TvGuideController extends Controller
{
    private const CACHE_SECONDS = 60;
    private const MAX_PER_CHANNEL = 60;
    private const MAX_SINGLE_CHANNEL = 150;

    public function guide(Request $request)
    {
        $now = now()->timestamp;
        $until = (int) $request->query('until', 0);
        if ($until <= $now) {
            $until = $now + 36 * 3600;
        }
        $until = min($until, $now + 72 * 3600);

        $channelId = $request->query('channel_id');

        $query = LiveTvChannel::select(['id', 'status'])
            ->with([
                'TvChannelStreamContentMappings:id,tv_channel_id,api_key',
            ])
            ->where('status', 1)
            ->whereNull('deleted_at');

        if ($channelId !== null && $channelId !== '') {
            $query->where('id', (int) $channelId);
        }

        $channels = $query->get();
        $limit = $channelId ? self::MAX_SINGLE_CHANNEL : self::MAX_PER_CHANNEL;

        // Fetch every uncached external schedule at once.
        $urls = [];
        foreach ($channels as $channel) {
            $url = $this->schedulesUrl($channel);
            if ($url && !Cache::has($this->cacheKey($url))) {
                $urls[$channel->id] = $url;
            }
        }

        if (!empty($urls)) {
            try {
                $responses = Http::pool(function ($pool) use ($urls) {
                    $requests = [];
                    foreach ($urls as $id => $url) {
                        $requests[] = $pool->as((string) $id)->timeout(6)->acceptJson()->get($url);
                    }

                    return $requests;
                });

                foreach ($urls as $id => $url) {
                    $response = $responses[(string) $id] ?? null;
                    if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                        Cache::put($this->cacheKey($url), $this->parseExternal($response->json('schedules', [])), self::CACHE_SECONDS);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $result = [];
        foreach ($channels as $channel) {
            $programs = [];
            $url = $this->schedulesUrl($channel);

            if ($url) {
                $programs = Cache::get($this->cacheKey($url), []);
            } elseif ($this->scheduleEnabled($channel)) {
                $programs = Cache::remember('tv_guide_stored:'.$channel->id, self::CACHE_SECONDS, function () use ($channel) {
                    return $channel->schedules()
                        ->where('end_at', '>', now()->subHour())
                        ->orderBy('start_at')
                        ->limit(400)
                        ->get(['title', 'start_at', 'end_at'])
                        ->map(fn ($s) => [
                            't' => $this->cleanTitle($s->title),
                            's' => optional($s->start_at)->timestamp,
                            'e' => optional($s->end_at)->timestamp,
                        ])
                        ->filter(fn ($p) => $p['s'] && $p['e'])
                        ->values()
                        ->all();
                });
            }

            $upcoming = [];
            foreach ($programs as $p) {
                if ($p['e'] <= $now || $p['s'] >= $until) {
                    continue;
                }
                $upcoming[] = $p;
                if (count($upcoming) >= $limit) {
                    break;
                }
            }

            $result[(string) $channel->id] = $upcoming;
        }

        return response()->json([
            'status' => true,
            'now' => $now,
            'channels' => (object) $result,
        ]);
    }

    private function cacheKey(string $url): string
    {
        return 'tv_guide_ext:'.sha1($url);
    }

    private function scheduleEnabled(LiveTvChannel $channel): bool
    {
        return StatSetting::get("schedule_enabled:livetv:{$channel->id}", '1') === '1';
    }

    private function schedulesUrl(LiveTvChannel $channel): ?string
    {
        if (!$this->scheduleEnabled($channel)) {
            return null;
        }

        $value = trim((string) optional($channel->TvChannelStreamContentMappings)->api_key);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $value)) {
            return $value;
        }

        return 'https://stream.ezway.tv/api/public/schedules/'.rawurlencode($value);
    }

    /** Sorted programs ending after one hour ago: [['t' => title, 's' => start, 'e' => end], ...] */
    private function parseExternal($schedules): array
    {
        if (!is_array($schedules)) {
            return [];
        }

        $cutoff = now()->subHour()->timestamp;
        $programs = [];

        foreach ($schedules as $item) {
            if (!is_array($item)) {
                continue;
            }
            $tz = $item['timezone'] ?? 'UTC';
            $start = $this->timestamp($item['start_time'] ?? $item['start_at'] ?? null, $tz);
            $end = $this->timestamp($item['end_time'] ?? $item['end_at'] ?? null, $tz);
            if (!$start || !$end || $end <= $cutoff) {
                continue;
            }
            $programs[] = [
                't' => $this->cleanTitle($item['media']['title'] ?? $item['title'] ?? null),
                's' => $start,
                'e' => $end,
            ];
        }

        usort($programs, fn ($a, $b) => $a['s'] <=> $b['s']);

        return $programs;
    }

    private function timestamp(?string $value, ?string $tz): ?int
    {
        if (!$value) {
            return null;
        }

        try {
            $value = trim($value);
            if (preg_match('/(?:z|[+-]\d{2}:?\d{2})$/i', $value)) {
                return Carbon::parse($value)->timestamp;
            }

            return Carbon::parse($value, $tz ?: 'UTC')->timestamp;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Same cleanup as the website (drops trailing "_converted", "copy 2", etc.). */
    private function cleanTitle(?string $value): string
    {
        $title = trim(preg_replace('/\s+/', ' ', (string) $value));
        $previous = '';

        while ($title !== '' && $title !== $previous) {
            $previous = $title;
            $title = preg_replace('/(?:[\s_-]*\((?:converted|copy(?:[\s_-]*\d+)?)\))$/i', '', $title);
            $title = preg_replace('/(?:[\s_-]+(?:converted|copy(?:[\s_-]*\d+)?))$/i', '', $title);
            $title = trim(preg_replace('/[\s_-]+$/', '', $title));
        }

        return $title !== '' ? $title : 'Untitled program';
    }
}

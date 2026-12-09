<?php

namespace App\Services;

use App\Models\TvLoginSession;
use Illuminate\Support\Facades\Cache;

/**
 * Short, human-typeable codes for TV sign-in (Roku and other TV apps).
 *
 * A TV starts a TvLoginSession (UUID, 5-minute expiry) and shows a code such as
 * "K7P-4XR". A signed-in user enters it at ezway.tv/activate, which confirms the
 * session; the TV's existing /api/tv/check-session poll then receives its token.
 * Codes live only in the cache, so no schema change is needed.
 */
final class TvActivationCodes
{
    // No 0/O, 1/I/L, so codes survive being read off a TV screen.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const LENGTH = 6;

    public static function issue(TvLoginSession $session): string
    {
        $ttl = (int) max(60, now()->diffInSeconds($session->expires_at, false));

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if (Cache::add(self::key($code), $session->session_id, $ttl)) {
                return $code;
            }
        }

        throw new \RuntimeException('Could not allocate a TV activation code.');
    }

    /** Uppercases and strips spaces/dashes; returns '' if the input cannot be a code. */
    public static function normalize(?string $input): string
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $input));

        return preg_match('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/', $code) ? $code : '';
    }

    public static function display(string $code): string
    {
        return substr($code, 0, 3).'-'.substr($code, 3);
    }

    /** Pending (unconfirmed, unexpired) session for a code, or null. */
    public static function pendingSession(string $code): ?TvLoginSession
    {
        if ($code === '') {
            return null;
        }
        $sessionId = Cache::get(self::key($code));
        if (! $sessionId) {
            return null;
        }

        return TvLoginSession::where('session_id', $sessionId)
            ->whereNull('confirmed_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    public static function forget(string $code): void
    {
        Cache::forget(self::key($code));
    }

    public static function verificationUrl(?string $code = null): string
    {
        $url = rtrim((string) config('app.url'), '/').'/activate';

        return $code ? $url.'?code='.self::display($code) : $url;
    }

    private static function key(string $code): string
    {
        return 'tv_activation_code:'.$code;
    }
}

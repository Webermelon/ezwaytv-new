<?php

namespace App\Support;

/**
 * DigitalOcean Spaces links moved to the Spaces CDN, the same rule as eZWay Connect (App\Support\MediaUrl):
 *   https://sfo3.digitaloceanspaces.com/ezwaynetwork/x.jpg  →  https://ezwaynetwork.sfo3.cdn.digitaloceanspaces.com/x.jpg
 *   https://ezwayi.sfo3.digitaloceanspaces.com/x.webp       →  https://ezwayi.sfo3.cdn.digitaloceanspaces.com/x.webp
 * Signed (private) links stay as they are: the CDN would cache them past their expiry.
 * Same rule as eZWay Connect and eZWay Events.
 */
final class Cdn
{
    public static function url(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! str_contains($url, 'digitaloceanspaces.com') || self::isSigned($url)) {
            return $url === '' ? null : $url;
        }

        // Path style (region host, bucket in the path) → bucket host.
        $url = preg_replace(
            '~^(https?:)?//([a-z]{2,4}\d)\.digitaloceanspaces\.com/([a-z0-9][a-z0-9-]{1,61}[a-z0-9])(?=/|$|\?|#)~i',
            'https://$3.$2.digitaloceanspaces.com',
            $url,
        ) ?? $url;

        if (str_contains($url, '.cdn.digitaloceanspaces.com')) {
            return $url;
        }

        return preg_replace('~^(https?:)?//([a-z0-9-]+)\.([a-z]{2,4}\d)\.digitaloceanspaces\.com~i', 'https://$2.$3.cdn.digitaloceanspaces.com', $url) ?? $url;
    }

    /** Every Spaces link in a piece of text (a page, an event description, a feed). */
    public static function inText(string $text): string
    {
        if (! str_contains($text, 'digitaloceanspaces.com')) {
            return $text;
        }

        $text = preg_replace_callback(
            '~https?://[a-z0-9.-]*digitaloceanspaces\.com[^\s"\'<>)\\\\]*~i',
            fn (array $m) => (string) self::url($m[0]),
            $text,
        ) ?? $text;

        // The same links inside JSON written into a page ("https:\/\/sfo3.digitaloceanspaces.com\/…").
        return preg_replace_callback(
            '~https?:\\\\/\\\\/[a-z0-9.-]*digitaloceanspaces\.com(?:\\\\/[^\s"\'<>)\\\\]*)*~i',
            fn (array $m) => str_replace('/', '\\/', (string) self::url(str_replace('\\/', '/', $m[0]))),
            $text,
        ) ?? $text;
    }

    private static function isSigned(string $url): bool
    {
        return (bool) preg_match('~[?&](X-Amz-[A-Za-z]+|Signature|AWSAccessKeyId)=~', $url);
    }
}

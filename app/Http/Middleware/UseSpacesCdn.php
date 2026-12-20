<?php

namespace App\Http\Middleware;

use App\Support\Cdn;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every DigitalOcean Spaces link eZWay TV sends (API answers for the site and the apps, pages such as the
 * video embed shown in eZWay Connect, redirects) points at the Spaces CDN, so videos and images load from
 * the CDN. The admin (/app, /admin) is left alone so editors keep seeing and saving the stored links.
 */
class UseSpacesCdn
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('app', 'app/*', 'admin', 'admin/*')) {
            return $response;
        }

        try {
            if ($response instanceof RedirectResponse) {
                $to = $response->getTargetUrl();
                if (str_contains($to, 'digitaloceanspaces.com')) {
                    $response->setTargetUrl((string) Cdn::url($to));
                }

                return $response;
            }

            $body = $response->getContent();
            if (! is_string($body) || ! str_contains($body, 'digitaloceanspaces.com')) {
                return $response; // also streamed and file downloads (no body here)
            }

            if ($response instanceof JsonResponse) {
                $response->setData($this->convert($response->getData()));
            } elseif (preg_match('~^(text/|application/([a-z+.-]*\+)?(xml|json))~i', (string) $response->headers->get('Content-Type'))) {
                $original = $response->original ?? null; // the view that drew it, kept for anything that inspects it
                $response->setContent(Cdn::inText($body));
                if ($original !== null) {
                    $response->original = $original;
                }
            }
        } catch (\Throwable $e) {
            report($e); // never break a page over this: it is served as it was
        }

        return $response;
    }

    private function convert(mixed $value): mixed
    {
        if (is_string($value)) {
            return Cdn::inText($value);
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->convert($v);
            }
        } elseif ($value instanceof \stdClass) {
            foreach (get_object_vars($value) as $k => $v) {
                $value->{$k} = $this->convert($v);
            }
        }

        return $value;
    }
}

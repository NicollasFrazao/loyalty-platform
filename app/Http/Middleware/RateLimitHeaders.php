<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The middleware that rewrites the `X-RateLimit-*` headers of Laravel's throttle into the IETF
 * httpapi ones, named after the limiter: `RateLimit-Policy: "auth";q=10;w=60` and `RateLimit:
 * "auth";r=7;t=42`.
 *
 * A 429 keeps its `Retry-After`.
 *
 * It goes before `throttle:<policy>` in the route's middleware, so it sees the response, a 429
 * included, after the throttle has set its headers.
 */
final readonly class RateLimitHeaders
{
    /**
     * The headers of Laravel's throttle, replaced.
     */
    private const array LEGACY = ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'];

    /**
     * Passes the request on and rewrites the headers of its response.
     *
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     * @param  string  $policy  The name of the limiter, as given to `RateLimiter::for()`.
     */
    public function handle(Request $request, Closure $next, string $policy): Response
    {
        $response = $next($request);
        $limit = $this->limit($request, $policy);
        $remaining = $response->headers->get('X-RateLimit-Remaining');

        if (
            ! $limit instanceof Limit
            || $remaining === null
        ) {
            return $response;
        }

        $reset = $this->reset($response, $policy, $limit);

        foreach (self::LEGACY as $legacy) {
            $response->headers->remove($legacy);
        }

        $response->headers->set('RateLimit-Policy', sprintf('"%s";q=%d;w=%d', $policy, $limit->maxAttempts, $limit->decaySeconds));
        $response->headers->set('RateLimit', sprintf('"%s";r=%d;t=%d', $policy, (int) $remaining, $reset));

        return $response;
    }

    /**
     * The seconds until the window resets: a 429's `Retry-After`, otherwise the wait of the key the
     * throttle counted the request under.
     */
    private function reset(Response $response, string $policy, Limit $limit): int
    {
        $retryAfter = $response->headers->get('Retry-After');

        if (
            $retryAfter !== null
            && ctype_digit($retryAfter)
        ) {
            return (int) $retryAfter;
        }

        $key = is_string($limit->key) ? $limit->key : '';

        // ThrottleRequests keys a named limit as md5(name.key), or as name:key once
        // ThrottleRequests::shouldHashKeys(false) is set; the one it counted has attempts.
        foreach ([md5($policy.$key), $policy.':'.$key] as $candidate) {
            if (RateLimiter::attempts($candidate) > 0) {
                return RateLimiter::availableIn($candidate);
            }
        }

        return 0;
    }

    /**
     * The limit the named limiter sets for the request, or null when it sets none.
     */
    private function limit(Request $request, string $policy): ?Limit
    {
        $limiter = RateLimiter::limiter($policy);
        $limit = $limiter === null ? null : Arr::first(Arr::wrap($limiter($request)));

        return $limit instanceof Limit ? $limit : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The middleware that gives every request an id, sent back in `X-Request-Id` and shared with the
 * logs: the client's own when it is well formed, so a trace that started in the app or a gateway
 * goes on, a UUIDv7 otherwise.
 *
 * A malformed id is never echoed.
 */
final readonly class AssignRequestId
{
    /**
     * The header that carries the id, both ways.
     */
    public const string HEADER = 'X-Request-Id';

    /**
     * The key of the id in the request's attributes and in the log context.
     */
    private const string KEY = 'request_id';

    /**
     * The pattern of a client id worth keeping: a short token of printable ASCII, without spaces,
     * as a UUID is.
     */
    private const string WELL_FORMED = '/\A[\x21-\x7E]{1,128}\z/';

    /**
     * Passes the request on and sets the id on the response, whatever its status.
     *
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $id = self::of($request);
        Context::add(self::KEY, $id);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    /**
     * Returns the request's id, assigned the first time it is asked for.
     */
    public static function of(Request $request): string
    {
        $assigned = $request->attributes->get(self::KEY);

        if (is_string($assigned)) {
            return $assigned;
        }

        $sent = $request->headers->get(self::HEADER);
        $id = is_string($sent) && preg_match(self::WELL_FORMED, $sent) === 1 ? $sent : Str::uuid7()->toString();
        $request->attributes->set(self::KEY, $id);

        return $id;
    }
}

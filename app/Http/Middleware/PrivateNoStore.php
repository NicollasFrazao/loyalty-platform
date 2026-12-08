<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The middleware that keeps a customer's data out of every cache, shared or not: `Cache-Control:
 * private, no-store` on the routes that answer with it.
 */
final readonly class PrivateNoStore
{
    /**
     * Passes the request on and forbids storing the response.
     *
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

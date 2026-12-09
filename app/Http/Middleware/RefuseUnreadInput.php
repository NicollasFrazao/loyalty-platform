<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Requests\Api\ApiRequest;
use App\Http\Requests\Api\NoInputRequest;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The strict input of the customer API's routes that read none: a route whose action takes no
 * `ApiRequest` refuses every body field and query parameter with 422, as a route with one refuses
 * those its rules do not name.
 */
final readonly class RefuseUnreadInput
{
    /**
     * Takes the container that resolves, and so validates, the empty request.
     */
    public function __construct(private Container $container) {}

    /**
     * Passes the request on, or refuses its input.
     *
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     *
     * @throws ValidationException when a route that reads no input receives some.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (
            $route instanceof Route
            && $route->signatureParameters(['subClass' => ApiRequest::class]) === []
        ) {
            $this->container->make(NoInputRequest::class);
        }

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * The customer API's content negotiation: it answers JSON only, and reads a body only in the media
 * types the route accepts, `application/json` unless the route names others
 * (`NegotiateJson::class.':application/merge-patch+json'`).
 *
 * A body in one of those types must parse: Laravel reads a broken one as an empty object, so it is
 * refused here with 400, before validation sees it. An empty body is not checked.
 *
 * The `api` group runs it with no types; on a route that names its own, that instance steps aside
 * so the route's types apply.
 */
final readonly class NegotiateJson
{
    /**
     * The `Accept` values a JSON answer satisfies.
     */
    private const array ANSWERABLE = ['application/json', 'application/problem+json', 'application/*', '*/*'];

    /**
     * The media type of a body when the route names none.
     */
    private const string DEFAULT_BODY = 'application/json';

    /**
     * Passes the request on, or refuses it with 400, 406 or 415.
     *
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     * @param  string  ...$bodyTypes  The media types the route reads a body in.
     *
     * @throws NotAcceptableHttpException when `Accept` excludes JSON.
     * @throws UnsupportedMediaTypeHttpException when the body is in another media type.
     * @throws BadRequestHttpException when the body is not valid JSON.
     */
    public function handle(Request $request, Closure $next, string ...$bodyTypes): Response
    {
        if (
            $bodyTypes === []
            && $this->routeNamesBodyTypes($request)
        ) {
            return $next($request);
        }

        $accepted = $request->getAcceptableContentTypes();

        if (
            $accepted !== []
            && array_intersect(array_map(strtolower(...), $accepted), self::ANSWERABLE) === []
        ) {
            throw new NotAcceptableHttpException;
        }

        if (
            $this->hasBody($request)
            && ! in_array($this->bodyType($request), $bodyTypes === [] ? [self::DEFAULT_BODY] : $bodyTypes, true)
        ) {
            throw new UnsupportedMediaTypeHttpException;
        }

        if (
            $request->getContent() !== ''
            && ! json_validate($request->getContent())
        ) {
            throw new BadRequestHttpException;
        }

        return $next($request);
    }

    /**
     * Whether the route runs this middleware with its own body types too.
     */
    private function routeNamesBodyTypes(Request $request): bool
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return false;
        }

        return array_any(
            $route->gatherMiddleware(),
            static fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, self::class.':'),
        );
    }

    /**
     * Whether the request carries a body, raw or parsed from a form.
     */
    private function hasBody(Request $request): bool
    {
        return $request->getContent() !== ''
            || $request->request->count() > 0
            || $request->files->count() > 0;
    }

    /**
     * The body's media type, without its parameters (`charset`), in lower case.
     */
    private function bodyType(Request $request): string
    {
        $contentType = (string) $request->headers->get('Content-Type');

        return strtolower(trim(explode(';', $contentType)[0]));
    }
}

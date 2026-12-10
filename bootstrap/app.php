<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\IdentifyActingStaff;
use App\Http\Middleware\NegotiateJson;
use App\Http\Middleware\PrivateNoStore;
use App\Http\Middleware\RateLimitHeaders;
use App\Http\Middleware\RefuseUnreadInput;
use App\Http\Problems\ProblemRenderer;
use App\Http\Problems\ProblemResponse;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(static function (Middleware $middleware): void {
        // Global and first, so every answer carries X-Request-Id: a 404 for a route that does not exist too.
        $middleware->prepend(AssignRequestId::class);
        // The customer API answers JSON only, and reads JSON bodies unless a route names other types.
        $middleware->appendToGroup('api', NegotiateJson::class);
        // A route that reads no input refuses any, as a form request refuses the keys it does not name.
        $middleware->appendToGroup('api', RefuseUnreadInput::class);
        // Laravel sorts the middleware it knows by priority, authentication and the throttle first:
        // a request is negotiated and marked private before authentication, and the rate-limit
        // headers wrap the throttle, so they see its answers, a 429 included.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: NegotiateJson::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: PrivateNoStore::class);
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: RateLimitHeaders::class);
        // Input is checked where a form request would check it: after authentication and the throttle.
        $middleware->appendToPriorityList(after: ThrottleRequests::class, append: RefuseUnreadInput::class);
        // A guest is sent to the sign-in page, a signed-in staff member away from it.
        $middleware->redirectGuestsTo(static fn (): string => route('login'));
        $middleware->redirectUsersTo(static fn (): string => route('back-office'));
        // `acting` checks the assignment of the signed-in staff member to the route's {company} and
        // provides the ActingStaff; `module:vouchers`, after it, lets a route answer only while the
        // company has the module.
        $middleware->alias(['acting' => IdentifyActingStaff::class, 'module' => EnsureModuleEnabled::class]);
    })
    ->withExceptions(static function (Exceptions $exceptions): void {
        // Every error of the customer API is a problem details document (ADR 0005); the back
        // office keeps Laravel's rendering (ADR 0006).
        $exceptions->render(
            static fn (Throwable $error, Request $request): ?ProblemResponse => $request->is('api/*')
                ? ProblemRenderer::render($error, $request)
                : null,
        );
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

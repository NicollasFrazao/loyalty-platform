<?php

declare(strict_types=1);

namespace App\Http\Problems;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The renderer that turns any exception thrown while answering the customer API into a problem
 * details response, so a client never sees Laravel's error page, an exception's message or a stack
 * trace.
 */
final readonly class ProblemRenderer
{
    /**
     * Renders the exception as a problem response, or returns null for one that already carries its
     * response.
     */
    public static function render(Throwable $error, Request $request): ?ProblemResponse
    {
        if ($error instanceof HttpResponseException) {
            return null;
        }

        return new ProblemResponse(self::problem($error), $request, self::headers($error));
    }

    /**
     * The problem the exception stands for; anything unexpected is an internal error.
     */
    private static function problem(Throwable $error): Problem
    {
        return match (true) {
            $error instanceof ProblemException => $error->problem,
            $error instanceof ValidationException => Problem::invalidFields($error->errors()),
            $error instanceof AuthenticationException => new Problem(ProblemCode::Unauthenticated),
            $error instanceof HttpExceptionInterface => new Problem(ProblemCode::forStatus($error->getStatusCode())),
            default => new Problem(ProblemCode::InternalError),
        };
    }

    /**
     * The headers the exception asks for (`Retry-After`, `Allow`), and the scheme a 401 expects.
     *
     * @return array<array-key, mixed>
     */
    private static function headers(Throwable $error): array
    {
        if ($error instanceof AuthenticationException) {
            return ['WWW-Authenticate' => 'Bearer'];
        }

        if (! $error instanceof HttpExceptionInterface) {
            return [];
        }

        return $error->getHeaders();
    }
}

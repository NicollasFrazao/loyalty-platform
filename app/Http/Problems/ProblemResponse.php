<?php

declare(strict_types=1);

namespace App\Http\Problems;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A problem rendered as `application/problem+json`, carrying the id of the request it answers.
 */
final class ProblemResponse extends JsonResponse
{
    /**
     * The media type of every problem document (RFC 9457).
     */
    public const string MEDIA_TYPE = 'application/problem+json';

    /**
     * Renders the problem for the request.
     *
     * @param  array<array-key, mixed>  $headers  Headers the problem carries (`Retry-After`, `Allow`).
     */
    public function __construct(Problem $problem, Request $request, array $headers = [])
    {
        parent::__construct(
            $problem->toArray(AssignRequestId::of($request)),
            $problem->status(),
            [...$headers, 'Content-Type' => self::MEDIA_TYPE],
        );
    }
}

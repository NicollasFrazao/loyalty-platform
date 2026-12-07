<?php

declare(strict_types=1);

use App\Http\Problems\ProblemCode;
use App\Http\Problems\ProblemException;

/*
 * A problem exception carries the problem it is answered with, extension members included, and the
 * status of its code.
 */

it('carries its problem, with its extension members, and the status of its code', function (): void {
    $cause = new RuntimeException('internal');
    $error = new ProblemException(ProblemCode::Conflict, ['allowed_from' => '2026-12-07T13:00:00+00:00'], $cause);

    expect($error->getStatusCode())->toBe(409)
        ->and($error->getMessage())->toBe(ProblemCode::Conflict->detail())
        ->and($error->getPrevious())->toBe($cause)
        ->and($error->problem->code)->toBe(ProblemCode::Conflict)
        ->and($error->problem->toArray('req-1'))->toHaveKey('allowed_from', '2026-12-07T13:00:00+00:00');
});

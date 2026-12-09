<?php

declare(strict_types=1);

use App\Http\Problems\Problem;
use App\Http\Problems\ProblemCode;

/*
 * A problem document's members come from its code alone, and a validation failure points at each
 * field of the body with a JSON Pointer.
 */

it('renders the members of its code with the request id', function (): void {
    $problem = new Problem(ProblemCode::NotFound);

    expect($problem->toArray('req-1'))->toBe([
        'type' => '/problems/not-found',
        'title' => 'Not found',
        'status' => 404,
        'detail' => 'Nothing is at this URL.',
        'code' => 'not_found',
        'request_id' => 'req-1',
    ]);
});

it('lists every message of every invalid field', function (): void {
    $problem = Problem::invalidFields([
        'phone' => ['The phone is required.'],
        'items.0.x' => ['Too long.', 'Not a number.'],
    ]);

    expect($problem->status())->toBe(422)
        ->and($problem->toArray('req-1'))->toMatchArray([
            'code' => 'validation_failed',
            'errors' => [
                ['pointer' => '/phone', 'detail' => 'The phone is required.'],
                ['pointer' => '/items/0/x', 'detail' => 'Too long.'],
                ['pointer' => '/items/0/x', 'detail' => 'Not a number.'],
            ],
        ]);
});

it('adds its extension members after the standard ones', function (): void {
    $problem = new Problem(ProblemCode::Conflict, extensions: ['allowed_from' => '2026-12-07T13:00:00+00:00']);

    expect($problem->status())->toBe(409)
        ->and($problem->toArray('req-1'))->toBe([
            'type' => '/problems/conflict',
            'title' => 'Conflict',
            'status' => 409,
            'detail' => "The request conflicts with the resource's current state.",
            'code' => 'conflict',
            'request_id' => 'req-1',
            'allowed_from' => '2026-12-07T13:00:00+00:00',
        ]);
});

it('converts a field in dot notation to a JSON Pointer', function (string $field, string $pointer): void {
    expect(Problem::pointer($field))->toBe($pointer);
})->with([
    ['birth_date', '/birth_date'],
    ['items.0.x', '/items/0/x'],
    ['a/b', '/a~1b'],
    ['m~n', '/m~0n'],
]);

it('names a field of the query string by its parameter, and any other by its pointer', function (): void {
    $problem = Problem::invalidFields(['limit' => ['Too big.'], 'filter.status' => ['Unknown.'], 'name' => ['Too long.', 'Not text.']], ['limit', 'filter']);

    expect($problem->errors)->toBe([
        ['parameter' => 'limit', 'detail' => 'Too big.'],
        ['parameter' => 'filter[status]', 'detail' => 'Unknown.'],
        ['pointer' => '/name', 'detail' => 'Too long.'],
        ['pointer' => '/name', 'detail' => 'Not text.'],
    ]);
});

it('gives each code its status, its type and its title', function (ProblemCode $code, int $status, string $type, string $title): void {
    expect($code->status())->toBe($status)
        ->and($code->type())->toBe($type)
        ->and($code->title())->toBe($title)
        ->and($code->detail())->not->toBeEmpty()
        ->and(ProblemCode::forStatus($status))->toBe($code);
})->with([
    [ProblemCode::InvalidRequest, 400, '/problems/invalid-request', 'Invalid request'],
    [ProblemCode::Unauthenticated, 401, '/problems/unauthenticated', 'Unauthenticated'],
    [ProblemCode::Forbidden, 403, '/problems/forbidden', 'Forbidden'],
    [ProblemCode::NotFound, 404, '/problems/not-found', 'Not found'],
    [ProblemCode::MethodNotAllowed, 405, '/problems/method-not-allowed', 'Method not allowed'],
    [ProblemCode::NotAcceptable, 406, '/problems/not-acceptable', 'Not acceptable'],
    [ProblemCode::Conflict, 409, '/problems/conflict', 'Conflict'],
    [ProblemCode::PreconditionFailed, 412, '/problems/precondition-failed', 'Precondition failed'],
    [ProblemCode::ContentTooLarge, 413, '/problems/content-too-large', 'Content too large'],
    [ProblemCode::UnsupportedMediaType, 415, '/problems/unsupported-media-type', 'Unsupported media type'],
    [ProblemCode::ValidationFailed, 422, '/problems/validation-failed', 'Validation failed'],
    [ProblemCode::PreconditionRequired, 428, '/problems/precondition-required', 'Precondition required'],
    [ProblemCode::TooManyRequests, 429, '/problems/too-many-requests', 'Too many requests'],
    [ProblemCode::InternalError, 500, '/problems/internal-error', 'Internal error'],
    [ProblemCode::ServiceUnavailable, 503, '/problems/service-unavailable', 'Service unavailable'],
]);

it('takes a status outside the list for an internal error', function (): void {
    expect(ProblemCode::forStatus(418))->toBe(ProblemCode::InternalError);
});

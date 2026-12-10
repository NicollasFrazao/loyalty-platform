<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\CustomerRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
 * Every error of the customer API is a problem details document (ADR 0005) with the request's id,
 * whatever threw it; the back office keeps Laravel's pages. Each response also goes through the
 * OpenAPI contract check of Tests\TestCase.
 */
uses(RefreshDatabase::class);

it('answers 401 without a token, naming the scheme', function (): void {
    assertProblem(getJson('/api/v1/me'), 401, 'unauthenticated')
        ->assertHeader('WWW-Authenticate', 'Bearer');
});

it('answers 404 to a route that does not exist', function (): void {
    assertProblem(getJson('/api/v1/nothing-here'), 404, 'not_found');
});

it('answers 404 to a company that does not exist', function (): void {
    Sanctum::actingAs((new CustomerRecord)->forceFill(['id' => 1]));

    assertProblem(putJson('/api/v1/me/followed-companies/999'), 404, 'not_found');
});

it('answers 405 with the methods the resource allows', function (): void {
    assertProblem(postJson('/api/v1/me'), 405, 'method_not_allowed')
        ->assertHeader('Allow');
});

it('answers 422 with a pointer to each invalid field', function (): void {
    $response = postJson('/api/v1/auth/codes', ['phone' => '11 91234-5678']);

    assertProblem($response, 422, 'validation_failed')
        ->assertJsonPath('errors.0.pointer', '/phone');
});

it('answers 429 with Retry-After and the RateLimit headers only', function (): void {
    freezeTime();

    foreach (range(1, 10) as $attempt) {
        postJson('/api/v1/auth/codes', ['phone' => "invalid {$attempt}"])
            ->assertUnprocessable()
            ->assertHeader('RateLimit-Policy', '"auth";q=10;w=60')
            ->assertHeader('RateLimit', '"auth";r='.(10 - $attempt).';t=60');
    }

    $response = postJson('/api/v1/auth/codes', ['phone' => 'invalid']);

    assertProblem($response, 429, 'too_many_requests')
        ->assertHeader('Retry-After', '60')
        ->assertHeader('RateLimit-Policy', '"auth";q=10;w=60')
        ->assertHeader('RateLimit', '"auth";r=0;t=60')
        ->assertHeaderMissing('X-RateLimit-Limit')
        ->assertHeaderMissing('X-RateLimit-Remaining')
        ->assertHeaderMissing('X-RateLimit-Reset');
});

it('keeps the RateLimit reset when the throttle does not hash its keys', function (): void {
    freezeTime();
    ThrottleRequests::shouldHashKeys(false);

    try {
        postJson('/api/v1/auth/codes', ['phone' => 'invalid'])
            ->assertUnprocessable()
            ->assertHeader('RateLimit', '"auth";r=9;t=60');
    } finally {
        ThrottleRequests::shouldHashKeys();
    }
});

it('answers 403 to an operation the credential does not allow', function (): void {
    Route::get('/api/test/forbidden', static fn (): never => throw new AuthorizationException('secret'));

    assertProblem(getJson('/api/test/forbidden'), 403, 'forbidden');
});

it('answers 503 with Retry-After during maintenance', function (): void {
    app()->maintenanceMode()->activate(['retry' => 60]);

    try {
        $response = getJson('/api/v1/me');
    } finally {
        app()->maintenanceMode()->deactivate();
    }

    assertProblem($response, 503, 'service_unavailable')
        ->assertHeader('Retry-After', '60');
});

it('answers 500 with the request id alone, even in debug mode', function (): void {
    config(['app.debug' => true]);
    Route::get('/api/test/failure', static fn (): never => throw new RuntimeException('secret'));

    $response = getJson('/api/test/failure');

    assertProblem($response, 500, 'internal_error')
        ->assertJsonMissingPath('trace')
        ->assertJsonMissingPath('exception')
        ->assertJsonMissingPath('file');
    expect((string) $response->baseResponse->getContent())->not->toContain('secret')
        ->and(array_keys((array) $response->json()))->toBe(['type', 'title', 'status', 'detail', 'code', 'request_id']);
});

it('answers 406 when Accept excludes JSON', function (): void {
    assertProblem(getJson('/api/v1/me', ['Accept' => 'text/html']), 406, 'not_acceptable');
});

it('accepts any Accept that includes JSON', function (string $accept): void {
    assertProblem(getJson('/api/v1/me', ['Accept' => $accept]), 401, 'unauthenticated');
})->with([
    'application/json',
    'application/problem+json',
    '*/*',
    'text/html, application/*;q=0.8',
]);

it('answers 415 to a body that is not JSON', function (): void {
    $response = post('/api/v1/auth/codes', ['phone' => '+5511912345678'], ['Accept' => 'application/json']);

    assertProblem($response, 415, 'unsupported_media_type');
});

it('echoes a well-formed X-Request-Id', function (string $id): void {
    getJson('/api/v1/me', ['X-Request-Id' => $id])
        ->assertHeader('X-Request-Id', $id)
        ->assertJsonPath('request_id', $id);
})->with([
    'a UUID' => '0b7e6a52-3c1f-4a8e-9d2b-5f6c7e8a9b0c',
    'a short token' => 'app-7f3a:42',
]);

it('replaces a malformed X-Request-Id with a UUIDv7', function (string $id): void {
    $response = getJson('/api/v1/me', ['X-Request-Id' => $id]);

    expect($response->headers->get('X-Request-Id'))
        ->not->toBe($id)
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
})->with([
    'with a space' => 'not valid',
    'too long' => str_repeat('a', 129),
    'not ASCII' => 'pedido-çã',
]);

it('gives the back office a request id and keeps its pages', function (): void {
    get('/back-office/login')->assertOk()
        ->assertHeader('X-Request-Id')
        ->assertHeader('Content-Type', 'text/html; charset=utf-8');
    get('/back-office/nothing-here')->assertNotFound()
        ->assertHeader('X-Request-Id')
        ->assertHeader('Content-Type', 'text/html; charset=utf-8');
});

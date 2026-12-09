<?php

declare(strict_types=1);

use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ScratchRepository;
use Tests\TestCase;

use function Pest\Laravel\artisan;

/*
 * Feature tests boot the application; unit tests are plain PHP and must stay that way, so the domain
 * tests of the next phases run without Laravel.
 */
pest()->extend(TestCase::class)->in('Feature');

afterEach(function (): void {
    ScratchRepository::deleteAll();
});

/**
 * Asserts the response is a problem details document of the code, whose `request_id` is the
 * response's `X-Request-Id`.
 *
 * @param  TestResponse<Response>  $response  The response of the API.
 * @return TestResponse<Response>
 */
function assertProblem(TestResponse $response, int $status, string $code): TestResponse
{
    $response->assertStatus($status)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', $code)
        ->assertJsonPath('status', $status)
        ->assertJsonPath('type', '/problems/'.str_replace('_', '-', $code))
        ->assertJsonPath('request_id', $response->headers->get('X-Request-Id'));

    expect($response->headers->get('X-Request-Id'))->toBeString()->toMatch('/^\S+$/');

    return $response;
}

/**
 * Returns the invalid fields of a validation problem: each pointer, or query parameter, with its
 * messages.
 *
 * @param  TestResponse<Response>  $response  The response of the API.
 * @return array<string, list<string>>
 */
function invalidFields(TestResponse $response): array
{
    assertProblem($response, 422, 'validation_failed');
    $fields = [];

    foreach ((array) $response->json('errors') as $error) {
        $error = (array) $error;
        $pointer = $error['pointer'] ?? $error['parameter'] ?? null;
        $detail = $error['detail'] ?? null;
        $fields[is_string($pointer) ? $pointer : ''][] = is_string($detail) ? $detail : '';
    }

    return $fields;
}

/**
 * Runs an Artisan command with its output captured, so the test can assert on it.
 *
 * @throws LogicException when console output mocking is off, which no test here does.
 */
function command(string $command): PendingCommand
{
    $pending = artisan($command);

    if (! $pending instanceof PendingCommand) {
        throw new LogicException('Console output mocking is off; the command cannot be asserted on.');
    }

    return $pending;
}

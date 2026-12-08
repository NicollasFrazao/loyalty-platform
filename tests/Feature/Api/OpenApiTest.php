<?php

declare(strict_types=1);

use App\Http\Problems\ProblemCode;
use Illuminate\Support\Facades\Route;

/*
 * docs/api/openapi.json describes the customer API: every route under api/v1 is in it, and it
 * describes no route that does not exist. Every response names its request id, and every error is
 * a problem document (ADR 0005). Tests\TestCase checks each response of the suite against it.
 */

/**
 * Lists the operations of the routes under api/v1, as "METHOD /path" with the document's base
 * removed.
 *
 * @return list<string>
 */
function apiRoutes(): array
{
    $operations = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $operations[] = $method.' '.substr($route->uri(), strlen('api/v1'));
        }
    }

    sort($operations);

    return $operations;
}

/**
 * Decodes docs/api/openapi.json.
 *
 * @return array<array-key, mixed>
 *
 * @throws JsonException when the document is not JSON.
 * @throws UnexpectedValueException when it is not an object.
 */
function openApiDocument(): array
{
    $document = json_decode((string) file_get_contents(base_path('docs/api/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

    return is_array($document) ? $document : throw new UnexpectedValueException('The OpenAPI document is not an object.');
}

/**
 * Follows a local `$ref` of the document to the object it points at, or returns the node itself
 * when it is not one.
 *
 * @param  array<array-key, mixed>  $document  The document the reference points into.
 * @return array<array-key, mixed>
 *
 * @throws UnexpectedValueException when the reference leads nowhere.
 */
function dereference(array $document, mixed $node): array
{
    $node = is_array($node) ? $node : [];
    $reference = $node['$ref'] ?? null;

    if (! is_string($reference)) {
        return $node;
    }

    foreach (array_slice(explode('/', $reference), 1) as $token) {
        $document = $document[str_replace(['~1', '~0'], ['/', '~'], $token)] ?? throw new UnexpectedValueException("Nothing is at {$reference}.");
        $document = is_array($document) ? $document : [];
    }

    return dereference(openApiDocument(), $document);
}

/**
 * Lists the paths of docs/api/openapi.json, each with its operations by lower-case method.
 *
 * @return array<string, array<string, mixed>>
 *
 * @throws JsonException when the document is not JSON.
 * @throws UnexpectedValueException when it has no paths.
 */
function openApiPaths(): array
{
    $document = openApiDocument();

    if (! is_array($document['paths'] ?? null)) {
        throw new UnexpectedValueException('The OpenAPI document has no paths.');
    }

    $paths = [];

    foreach ($document['paths'] as $path => $item) {
        $paths[(string) $path] = [];

        foreach (is_array($item) ? $item : [] as $method => $operation) {
            $paths[(string) $path][(string) $method] = $operation;
        }
    }

    return $paths;
}

/**
 * Lists the operations the document describes, as "METHOD /path".
 *
 * @return list<string>
 *
 * @throws JsonException when the document is not JSON.
 */
function documentedOperations(): array
{
    $operations = [];

    foreach (openApiPaths() as $path => $item) {
        foreach (array_intersect(array_keys($item), ['get', 'post', 'put', 'patch', 'delete']) as $method) {
            $operations[] = strtoupper($method).' '.$path;
        }
    }

    sort($operations);

    return $operations;
}

it('describes every route of the customer API, and nothing else', function (): void {
    expect(apiRoutes())->not->toBeEmpty()
        ->toBe(documentedOperations());
});

it('declares the bearer token on every route that asks for one', function (): void {
    $paths = openApiPaths();

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }

        $path = substr($route->uri(), strlen('api/v1'));
        $secured = in_array('auth:sanctum', $route->gatherMiddleware(), true);

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $operation = $paths[$path][strtolower($method)] ?? [];

            expect(is_array($operation) && isset($operation['security']))->toBe($secured, "{$method} {$path}");
        }
    }
});

it('names the request id on every response, and answers every error with a problem', function (): void {
    $document = openApiDocument();

    foreach (openApiPaths() as $path => $item) {
        foreach (array_intersect_key($item, array_flip(['get', 'post', 'put', 'patch', 'delete'])) as $method => $operation) {
            $responses = is_array($operation) && is_array($operation['responses'] ?? null) ? $operation['responses'] : [];

            expect(array_keys($responses))->toContain(406, 429, 500);

            foreach ($responses as $status => $response) {
                $response = dereference($document, $response);
                $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
                $content = is_array($response['content'] ?? null) ? $response['content'] : [];

                expect($headers)->toHaveKey('X-Request-Id', message: "{$method} {$path} {$status}");

                if ((int) $status < 400) {
                    continue;
                }

                $problem = is_array($content['application/problem+json'] ?? null) ? $content['application/problem+json'] : [];
                $schema = dereference($document, $problem['schema'] ?? null);

                expect(array_keys($content))->toBe(['application/problem+json'], "{$method} {$path} {$status}")
                    ->and($schema['required'] ?? $schema['allOf'] ?? null)->not->toBeNull()
                    ->and($problem)->toHaveKey('examples');
            }
        }
    }
});

it('documents every problem code with its type', function (): void {
    $problem = dereference(openApiDocument(), ['$ref' => '#/components/schemas/Problem']);
    $properties = is_array($problem['properties'] ?? null) ? $problem['properties'] : [];
    $codes = array_map(static fn (ProblemCode $code): string => $code->value, ProblemCode::cases());
    $types = array_map(static fn (ProblemCode $code): string => $code->type(), ProblemCode::cases());

    expect(dereference([], $properties['code'] ?? null)['enum'] ?? null)->toBe($codes)
        ->and(dereference([], $properties['type'] ?? null)['enum'] ?? null)->toBe($types);
});

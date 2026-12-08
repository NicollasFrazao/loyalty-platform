<?php

declare(strict_types=1);

namespace Tests\Support\OpenApi;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Testing\TestResponse;
use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * The checker of a response of the customer API against docs/api/openapi.json: the operation
 * documents the status, the body matches the schema of its media type, and every required header is
 * there and matches its schema.
 *
 * A response of a route that does not exist must be a `Problem`.
 *
 * The schemas are JSON Schema 2020-12, the dialect of OpenAPI 3.1, checked by opis/json-schema.
 */
final readonly class ResponseValidator
{
    /**
     * The id the document is registered under, so `$ref`s resolve inside it.
     */
    private const string DOCUMENT_ID = 'https://loyalty.test/openapi.json';

    /**
     * The path of the API's server, which the document's paths are relative to.
     */
    private const string BASE = 'api/v1';

    /**
     * Takes the document, decoded twice: as arrays to walk it, and as objects for the schema validator.
     *
     * @param  array<array-key, mixed>  $document  The document as arrays.
     */
    private function __construct(private array $document, private Validator $validator) {}

    /**
     * Builds the validator of the document at the path.
     *
     * @throws JsonException when the document is not JSON.
     * @throws UnexpectedValueException when it is not an object.
     */
    public static function of(string $path): self
    {
        $json = (string) file_get_contents($path);
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($document)) {
            throw new UnexpectedValueException("{$path} is not an OpenAPI document.");
        }

        $schema = json_decode($json, flags: JSON_THROW_ON_ERROR);

        if (! is_object($schema)) {
            throw new UnexpectedValueException("{$path} is not an OpenAPI document.");
        }

        $validator = new Validator;
        $validator->setMaxErrors(5);
        $validator->resolver()?->registerRaw($schema, self::DOCUMENT_ID);

        return new self($document, $validator);
    }

    /**
     * Fails the test when the response does not match what the document says of it.
     *
     * @param  TestResponse<Response>  $response  The response the request got.
     *
     * @throws JsonException when the body is not JSON.
     */
    public function validate(Request $request, TestResponse $response): void
    {
        $route = $request->route();
        $status = $response->baseResponse->getStatusCode();
        $context = "{$request->getMethod()} {$request->getPathInfo()} → {$status}";

        if (! $route instanceof Route) {
            $this->assertHeader($response, 'X-Request-Id', ['$ref' => '#/components/headers/X-Request-Id'], $context);
            $this->assertBody($response, '/components/schemas/Problem', $context);

            return;
        }

        [$pointer, $definition] = $this->resolve($this->responsePointer($route, $request->getMethod(), $status, $context));

        foreach ($this->members($definition['headers'] ?? []) as $name => $header) {
            $this->assertHeader($response, (string) $name, $header, $context);
        }

        $content = $this->members($definition['content'] ?? []);

        if ($content === []) {
            Assert::assertSame('', (string) $response->baseResponse->getContent(), "{$context}: the document gives this response no body.");

            return;
        }

        $mediaType = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));
        Assert::assertArrayHasKey($mediaType, $content, "{$context}: {$mediaType} is not a documented media type.");
        $this->assertBody($response, $pointer.'/content/'.$this->token($mediaType).'/schema', $context);
    }

    /**
     * The pointer of the response the document gives the route's operation for the status.
     */
    private function responsePointer(Route $route, string $method, int $status, string $context): string
    {
        $path = substr($route->uri(), strlen(self::BASE));
        $operation = strtolower($method === 'HEAD' ? 'GET' : $method);
        $responses = $this->node('/paths/'.$this->token($path).'/'.$operation.'/responses');

        Assert::assertArrayHasKey((string) $status, $responses, "{$context}: the document does not describe this status.");

        return '/paths/'.$this->token($path).'/'.$operation.'/responses/'.$status;
    }

    /**
     * Fails unless the header is present, when the document requires it, and matches its schema.
     *
     * @param  TestResponse<Response>  $response  The response the request got.
     * @param  mixed  $header  The header object, or a `$ref` to one.
     */
    private function assertHeader(TestResponse $response, string $name, mixed $header, string $context): void
    {
        $reference = $this->members($header)['$ref'] ?? null;
        [$pointer, $definition] = is_string($reference) ? $this->resolve(substr($reference, 1)) : ['', $this->members($header)];
        $value = $response->headers->get($name);

        if ($value === null) {
            Assert::assertNotTrue($definition['required'] ?? false, "{$context}: the required header {$name} is missing.");

            return;
        }

        Assert::assertNotSame('', $pointer, "{$context}: the header {$name} must be a component, so its schema can be checked.");
        $schema = $this->members($definition['schema'] ?? []);
        $data = ($schema['type'] ?? null) === 'integer' && ctype_digit($value) ? (int) $value : $value;
        $this->assertMatches($data, $pointer.'/schema', "{$context}: header {$name}");
    }

    /**
     * Fails unless the JSON body matches the schema at the pointer.
     *
     * @param  TestResponse<Response>  $response  The response the request got.
     *
     * @throws JsonException when the body is not JSON.
     */
    private function assertBody(TestResponse $response, string $pointer, string $context): void
    {
        $this->assertMatches(json_decode((string) $response->baseResponse->getContent(), flags: JSON_THROW_ON_ERROR), $pointer, "{$context}: body");
    }

    /**
     * Fails unless the data matches the schema at the pointer of the document.
     */
    private function assertMatches(mixed $data, string $pointer, string $context): void
    {
        $error = $this->validator->validate($data, self::DOCUMENT_ID.'#'.$pointer)->error();
        $messages = $error instanceof ValidationError ? (new ErrorFormatter)->format($error, false) : [];

        Assert::assertNull($error, "{$context} does not match {$pointer}: ".json_encode($messages, JSON_UNESCAPED_SLASHES));
    }

    /**
     * The object at the pointer, after every `$ref` it is, with the pointer it was found at.
     *
     * @return array{string, array<array-key, mixed>}
     */
    private function resolve(string $pointer): array
    {
        $node = $this->node($pointer);
        $reference = $node['$ref'] ?? null;

        return is_string($reference) ? $this->resolve(substr($reference, 1)) : [$pointer, $node];
    }

    /**
     * The object at a JSON Pointer of the document, its tokens percent-encoded.
     *
     * @return array<array-key, mixed>
     */
    private function node(string $pointer): array
    {
        $node = $this->document;

        foreach (array_slice(explode('/', $pointer), 1) as $token) {
            $key = str_replace(['~1', '~0'], ['/', '~'], rawurldecode($token));
            Assert::assertArrayHasKey($key, $node, "The document has nothing at {$pointer}.");
            $node = $this->members($node[$key] ?? null);
        }

        return $node;
    }

    /**
     * The members of a node, or none when it is not an object.
     *
     * @return array<array-key, mixed>
     */
    private function members(mixed $node): array
    {
        return is_array($node) ? $node : [];
    }

    /**
     * A key as a token of a JSON Pointer in a URI fragment.
     */
    private function token(string $key): string
    {
        return rawurlencode(str_replace(['~', '/'], ['~0', '~1'], $key));
    }
}

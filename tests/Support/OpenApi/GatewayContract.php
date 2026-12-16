<?php

declare(strict_types=1);

namespace Tests\Support\OpenApi;

use Illuminate\Http\Client\Request;
use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use UnexpectedValueException;

/**
 * The checker of a request the platform sends to message-gateway's `POST /v1/messages` against the
 * pinned copy of the gateway's OpenAPI document in tests/Fixtures/message-gateway/openapi.json: the
 * body matches the operation's request schema and the `Idempotency-Key` its header schema.
 *
 * The copy names the gateway commit it was dumped from (`info.x-pinned`); refresh it when the
 * gateway's contract changes.
 */
final readonly class GatewayContract
{
    /**
     * The id the document is registered under, so `$ref`s resolve inside it.
     */
    private const string DOCUMENT_ID = 'https://message-gateway.test/openapi.json';

    /**
     * The pointer of the operation in the document.
     */
    private const string OPERATION = '#/paths/~1v1~1messages/post';

    /**
     * Takes the validator that holds the document.
     */
    private function __construct(private Validator $validator) {}

    /**
     * Builds the checker of the pinned document.
     *
     * @throws JsonException when the document is not JSON.
     * @throws UnexpectedValueException when it is not an object.
     */
    public static function pinned(): self
    {
        $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/message-gateway/openapi.json'), flags: JSON_THROW_ON_ERROR);

        if (! is_object($schema)) {
            throw new UnexpectedValueException('The pinned gateway document is not an object.');
        }

        $validator = new Validator;
        $validator->setMaxErrors(5);
        $validator->resolver()?->registerRaw($schema, self::DOCUMENT_ID);

        return new self($validator);
    }

    /**
     * Fails the test unless the request is a submission the gateway's contract accepts.
     *
     * @throws JsonException when the body is not JSON.
     */
    public function assertSubmission(Request $request): void
    {
        Assert::assertSame('POST', $request->method());
        Assert::assertStringEndsWith('/v1/messages', $request->url());
        Assert::assertMatchesRegularExpression('/^Bearer \S+$/', self::header($request, 'Authorization'));
        $this->assertMatches(self::header($request, 'Idempotency-Key'), self::OPERATION.'/parameters/0/schema', 'Idempotency-Key');
        $this->assertMatches(
            json_decode($request->body(), flags: JSON_THROW_ON_ERROR),
            self::OPERATION.'/requestBody/content/application~1json/schema',
            'the body',
        );
    }

    /**
     * Returns the first value of a header of the request, or an empty string without one.
     */
    public static function header(Request $request, string $name): string
    {
        $first = $request->header($name)[0] ?? null;

        return is_string($first) ? $first : '';
    }

    /**
     * Fails unless the data matches the schema at the pointer of the document.
     */
    private function assertMatches(mixed $data, string $pointer, string $context): void
    {
        $error = $this->validator->validate($data, self::DOCUMENT_ID.$pointer)->error();
        $messages = $error instanceof ValidationError ? (new ErrorFormatter)->format($error, false) : [];

        Assert::assertNull($error, "{$context} does not match the gateway's {$pointer}: ".json_encode($messages, JSON_UNESCAPED_SLASHES));
    }
}

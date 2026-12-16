<?php

declare(strict_types=1);

use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\CodeDeliveryThrottled;
use App\Domain\Customer\CodeDeliveryUnavailable;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\PhoneNumber;
use App\Infrastructure\Customer\GatewayOtpSender;
use App\Infrastructure\Customer\GatewaySettings;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\OpenApi\GatewayContract;
use Tests\Support\RecordingLogger;

/*
 * The contract of GatewayOtpSender with message-gateway's POST /v1/messages (ADR 0009): what it sends,
 * checked against the pinned copy of the gateway's OpenAPI document, and how it reads every answer.
 */

const GATEWAY_CODE = '482913';

/**
 * Builds the sender over the faked HTTP client, writing to the log.
 */
function gatewaySender(RecordingLogger $log): GatewayOtpSender
{
    return new GatewayOtpSender(
        app(HttpFactory::class),
        app(Translator::class),
        $log,
        new GatewaySettings('http://gateway.test', 'mgw_test_key', 'Loyalty Platform'),
    );
}

/**
 * Returns the delivery of a challenge whose code expires at 12:05 in São Paulo (15:05 UTC).
 */
function gatewayDelivery(string $reference = 'b5f1c0a2d3e4f5061728394a5b6c7d8e'): CodeDelivery
{
    return new CodeDelivery($reference, new DateTimeImmutable('2026-11-25 12:05:00', new DateTimeZone('America/Sao_Paulo')));
}

/**
 * Returns the gateway's 201 body for an SMS in the status.
 *
 * @return array<string, mixed>
 */
function gatewayMessage(string $status): array
{
    return [
        'id' => '0193b0f4-0000-7000-8000-000000000001',
        'status' => $status,
        'channel' => 'sms',
        'recipient' => '+5511912345678',
        'content' => ['text' => 'Your Loyalty Platform code is '.GATEWAY_CODE.'.', 'encoding' => 'gsm7', 'segments' => 1],
        'metadata' => ['purpose' => 'sign_in_code'],
        'scheduled_at' => null,
        'expires_at' => '2026-11-25T15:05:00Z',
        'attempts' => 0,
        'created_at' => '2026-11-25T15:00:00Z',
        'webhook_ids' => null,
        'events' => [],
    ];
}

/**
 * Returns a problem details body of the gateway.
 *
 * @param  list<array{pointer: string, detail: string}>  $errors  The invalid fields, if any.
 * @return array<string, mixed>
 */
function gatewayProblem(int $status, string $code, array $errors = []): array
{
    return ['type' => 'about:blank', 'title' => $code, 'status' => $status, 'detail' => $code, 'code' => $code, 'request_id' => 'req-1']
        + ($errors === [] ? [] : ['errors' => $errors]);
}

/**
 * Sends the code and returns what was thrown, if anything.
 */
function sendThroughGateway(RecordingLogger $log, ?CodeDelivery $delivery = null): ?Throwable
{
    try {
        gatewaySender($log)->send(PhoneNumber::from('+5511912345678'), GATEWAY_CODE, $delivery ?? gatewayDelivery());
    } catch (Throwable $error) {
        return $error;
    }

    return null;
}

it('submits one SMS that expires with the code, in the shape the gateway documents', function (): void {
    Http::fake(['gateway.test/*' => Http::response(gatewayMessage('queued'), 201)]);
    $log = new RecordingLogger;

    expect(sendThroughGateway($log))->toBeNull();

    Http::assertSentCount(1);
    Http::assertSent(static function (Request $request): bool {
        GatewayContract::pinned()->assertSubmission($request);

        return $request->url() === 'http://gateway.test/v1/messages'
            && GatewayContract::header($request, 'Authorization') === 'Bearer mgw_test_key'
            && GatewayContract::header($request, 'Idempotency-Key') === hash('sha256', 'sign_in_code:b5f1c0a2d3e4f5061728394a5b6c7d8e')
            && $request->data() === [
                'channel' => 'sms',
                'recipient' => '+5511912345678',
                'content' => ['text' => 'Your Loyalty Platform code is '.GATEWAY_CODE.'. It expires in 5 minutes.'],
                'expires_at' => '2026-11-25T15:05:00+00:00',
                'metadata' => ['purpose' => 'sign_in_code'],
            ];
    });
    expect($log->lines)->toBe([]);
});

it('writes the text in the app language', function (): void {
    app()->setLocale('pt_BR');
    Http::fake(['gateway.test/*' => Http::response(gatewayMessage('queued'), 201)]);

    sendThroughGateway(new RecordingLogger);

    Http::assertSent(static fn (Request $request): bool => $request['content'] === ['text' => 'Seu código do Loyalty Platform é '.GATEWAY_CODE.'. Ele expira em 5 minutos.']);
});

it('takes a 202 with the message queued as done too', function (): void {
    Http::fake(['gateway.test/*' => Http::response(gatewayMessage('queued'), 202)]);

    expect(sendThroughGateway(new RecordingLogger))->toBeNull();
});

it('keys every attempt of a challenge alike, and two challenges apart, never by the code', function (): void {
    Http::fake(['gateway.test/*' => Http::sequence()->pushFailedConnection()->push(gatewayMessage('queued'), 201)->push(gatewayMessage('queued'), 201)]);

    expect(sendThroughGateway(new RecordingLogger))->toBeNull()
        ->and(sendThroughGateway(new RecordingLogger, gatewayDelivery('0123456789abcdef0123456789abcdef')))->toBeNull();

    $keys = Http::recorded()->map(static fn (array $sent): string => GatewayContract::header($sent[0], 'Idempotency-Key'))->all();
    $challenge = GatewayOtpSender::idempotencyKey(gatewayDelivery());
    $other = GatewayOtpSender::idempotencyKey(gatewayDelivery('0123456789abcdef0123456789abcdef'));

    expect($keys)->toBe([$challenge, $challenge, $other])
        ->and($other)->not->toBe($challenge)
        ->and($challenge)->toBe(hash('sha256', 'sign_in_code:b5f1c0a2d3e4f5061728394a5b6c7d8e'))
        ->and($challenge)->not->toContain(GATEWAY_CODE)
        ->and($challenge)->not->toBe(GatewayOtpSender::idempotencyKey(new CodeDelivery(GATEWAY_CODE, gatewayDelivery()->expiresAt)));
});

it('answers a phone the gateway will not deliver to as invalid', function (int $status, array $body): void {
    Http::fake(['gateway.test/*' => Http::response($body, $status)]);

    $error = sendThroughGateway(new RecordingLogger);

    expect($error)->toBeInstanceOf(InvalidCustomerData::class)
        ->and($error?->getMessage())->toBe('Invalid phone: this phone cannot receive codes.');
})->with([
    'rejected, opted out' => [201, ['status' => 'rejected'] + gatewayMessage('rejected')],
    '422 on the recipient' => [422, gatewayProblem(422, 'validation_failed', [['pointer' => '/recipient', 'detail' => 'not a phone number']])],
]);

it('passes the gateway throttle on with its Retry-After', function (): void {
    Http::fake(['gateway.test/*' => Http::response(gatewayProblem(429, 'rate_limited'), 429, ['Retry-After' => '7'])]);

    $error = sendThroughGateway(new RecordingLogger);

    expect($error)->toBeInstanceOf(CodeDeliveryThrottled::class)
        ->and($error instanceof CodeDeliveryThrottled ? $error->retryAfter : null)->toBe(7);
});

it('answers a gateway that fails or is out of reach as unavailable', function (Closure $answer, int $retryAfter): void {
    Http::fake(['gateway.test/*' => $answer]);
    $log = new RecordingLogger;

    $error = sendThroughGateway($log);

    expect($error)->toBeInstanceOf(CodeDeliveryUnavailable::class)
        ->and($error instanceof CodeDeliveryUnavailable ? $error->retryAfter : null)->toBe($retryAfter)
        ->and($log->levels())->toBe(['warning']);
})->with([
    '500' => [static fn () => Http::response(gatewayProblem(500, 'internal_error'), 500), 30],
    '503 with Retry-After' => [static fn () => Http::response(gatewayProblem(503, 'queue_lagging'), 503, ['Retry-After' => '10']), 10],
    '409, the key in flight' => [static fn () => Http::response(gatewayProblem(409, 'idempotency_in_progress'), 409, ['Retry-After' => '1']), 1],
    'a timeout' => [static fn () => Http::failedConnection(), 30],
]);

it('logs a refused API key as an error and fails as a bug', function (int $status): void {
    Http::fake(['gateway.test/*' => Http::response(gatewayProblem($status, 'unauthorized'), $status)]);
    $log = new RecordingLogger;

    $error = sendThroughGateway($log);

    expect($error)->toBeInstanceOf(RuntimeException::class)
        ->and($error)->not->toBeInstanceOf(CodeDeliveryUnavailable::class)
        ->and($log->levels())->toBe(['error'])
        ->and($log->text())->toContain("refused the API key ({$status})");
})->with([401, 403]);

it('fails as a bug on an answer that blames the request', function (int $status, array $body): void {
    Http::fake(['gateway.test/*' => Http::response($body, $status)]);
    $log = new RecordingLogger;

    $error = sendThroughGateway($log);

    expect($error)->toBeInstanceOf(RuntimeException::class)
        ->and($error)->not->toBeInstanceOf(InvalidCustomerData::class)
        ->and($log->levels())->toBe(['error']);
})->with([
    '400' => [400, gatewayProblem(400, 'invalid_request')],
    '422 on another field' => [422, gatewayProblem(422, 'validation_failed', [['pointer' => '/expires_at', 'detail' => 'not after now']])],
    '422 without fields' => [422, gatewayProblem(422, 'idempotency_key_reused')],
]);

it('never writes the code to a log line or an exception, whatever the gateway answers', function (Closure $answer): void {
    Http::fake(['gateway.test/*' => $answer]);
    $log = new RecordingLogger;

    $error = sendThroughGateway($log);
    $thrown = '';

    for ($cause = $error; $cause instanceof Throwable; $cause = $cause->getPrevious()) {
        $thrown .= $cause->getMessage().$cause->getTraceAsString();
    }

    expect($log->text())->not->toContain(GATEWAY_CODE)
        ->and($thrown)->not->toContain(GATEWAY_CODE);
    Http::assertSent(static fn (Request $request): bool => ! str_contains((string) json_encode($request['metadata']), GATEWAY_CODE)
        && ! str_contains((string) json_encode($request->headers()), GATEWAY_CODE));
})->with([
    'queued' => [static fn () => Http::response(gatewayMessage('queued'), 201)],
    'rejected' => [static fn () => Http::response(gatewayMessage('rejected'), 201)],
    '401' => [static fn () => Http::response(gatewayProblem(401, 'unauthorized'), 401)],
    '400' => [static fn () => Http::response(gatewayProblem(400, 'invalid_request'), 400)],
    '429' => [static fn () => Http::response(gatewayProblem(429, 'rate_limited'), 429)],
    '503' => [static fn () => Http::response(gatewayProblem(503, 'queue_lagging'), 503)],
    'a timeout' => [static fn () => Http::failedConnection()],
]);

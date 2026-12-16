<?php

declare(strict_types=1);

use App\Domain\Customer\OtpSender;
use App\Infrastructure\Customer\GatewayOtpSender;
use App\Infrastructure\Customer\LogOtpSender;
use App\Providers\OneTimeCodeServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\OpenApi\GatewayContract;

use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

/*
 * POST /auth/codes with OTP_SENDER=gateway (ADR 0009): one SMS through message-gateway per code, and
 * every answer of the gateway mapped onto the API's; a code the gateway did not take does not count
 * against the phone's three codes in fifteen minutes.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    travelTo(new DateTimeImmutable('2026-11-25 12:00:00'));
    config([
        'services.otp.sender' => 'gateway',
        'services.message_gateway.url' => 'http://gateway.test',
        'services.message_gateway.key' => 'mgw_test_key',
    ]);
});

/**
 * Returns a problem details body of the gateway.
 *
 * @return array<string, mixed>
 */
function gatewayAnswer(int $status, string $code): array
{
    return ['type' => 'about:blank', 'title' => $code, 'status' => $status, 'detail' => $code, 'code' => $code, 'request_id' => 'req-1'];
}

it('sends one SMS that expires with the code, keyed by its challenge', function (): void {
    Http::fake(['gateway.test/*' => Http::response(['status' => 'queued'], 201)]);

    postJson('/api/v1/auth/codes', ['phone' => '+55 11 91234-5678'])->assertCreated();

    Http::assertSentCount(1);
    Http::assertSent(static function (Request $request): bool {
        GatewayContract::pinned()->assertSubmission($request);

        return $request['channel'] === 'sms'
            && $request['recipient'] === '+5511912345678'
            && $request['expires_at'] === '2026-11-25T12:05:00+00:00'
            && preg_match('/^[0-9a-f]{64}$/', GatewayContract::header($request, 'Idempotency-Key')) === 1;
    });
    expect(DB::table('one_time_codes')->count())->toBe(1);
});

it('gives every code its own idempotency key', function (): void {
    Http::fake(['gateway.test/*' => Http::response(['status' => 'queued'], 201)]);

    postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertCreated();
    postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertCreated();

    $keys = Http::recorded()->map(static fn (array $sent): string => GatewayContract::header($sent[0], 'Idempotency-Key'))->all();

    expect(array_unique($keys))->toHaveCount(2);
});

it('answers 503 with Retry-After when the gateway fails, and keeps no code', function (Closure $answer, string $retryAfter): void {
    Http::fake(['gateway.test/*' => $answer]);

    assertProblem(postJson('/api/v1/auth/codes', ['phone' => '+5511912345678']), 503, 'service_unavailable')
        ->assertHeader('Retry-After', $retryAfter);

    expect(DB::table('one_time_codes')->count())->toBe(0);
})->with([
    '503' => [static fn () => Http::response(gatewayAnswer(503, 'queue_lagging'), 503, ['Retry-After' => '10']), '10'],
    '500' => [static fn () => Http::response(gatewayAnswer(500, 'internal_error'), 500), '30'],
    'a timeout' => [static fn () => Http::failedConnection(), '30'],
]);

it('passes the gateway throttle on as 429 with its Retry-After', function (): void {
    Http::fake(['gateway.test/*' => Http::response(gatewayAnswer(429, 'rate_limited'), 429, ['Retry-After' => '7'])]);

    assertProblem(postJson('/api/v1/auth/codes', ['phone' => '+5511912345678']), 429, 'too_many_requests')
        ->assertHeader('Retry-After', '7');

    expect(DB::table('one_time_codes')->count())->toBe(0);
});

it('answers a phone that cannot receive codes as invalid', function (): void {
    Http::fake(['gateway.test/*' => Http::response(['status' => 'rejected'], 201)]);

    expect(invalidFields(postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])))
        ->toBe(['/phone' => ['Invalid phone: this phone cannot receive codes.']])
        ->and(DB::table('one_time_codes')->count())->toBe(0);
});

it('answers a refused API key as an internal error, logged', function (): void {
    Http::fake(['gateway.test/*' => Http::response(gatewayAnswer(401, 'unauthorized'), 401)]);
    $log = Log::spy();

    assertProblem(postJson('/api/v1/auth/codes', ['phone' => '+5511912345678']), 500, 'internal_error');

    $log->shouldHaveReceived('error')->withArgs(static fn (string $message): bool => str_contains($message, 'refused the API key (401)'));
});

it('does not count a code the gateway did not take against the phone', function (): void {
    Http::fake(['gateway.test/*' => Http::sequence()
        ->push(gatewayAnswer(503, 'queue_lagging'), 503)
        ->push(gatewayAnswer(503, 'queue_lagging'), 503)
        ->push(gatewayAnswer(503, 'queue_lagging'), 503)
        ->push(['status' => 'queued'], 201)
        ->push(['status' => 'queued'], 201)
        ->push(['status' => 'queued'], 201)
        ->push(['status' => 'queued'], 201)]);

    for ($failed = 1; $failed <= 3; $failed++) {
        postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertServiceUnavailable();
    }

    for ($sent = 1; $sent <= 3; $sent++) {
        postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertCreated();
    }

    postJson('/api/v1/auth/codes', ['phone' => '+5511912345678'])->assertTooManyRequests()->assertHeader('Retry-After', '900');
    Http::assertSentCount(6);
});

it('chooses the log sender by default and the gateway on OTP_SENDER=gateway', function (): void {
    expect(app(OtpSender::class))->toBeInstanceOf(GatewayOtpSender::class);

    config(['services.otp.sender' => 'log']);

    expect(app(OtpSender::class))->toBeInstanceOf(LogOtpSender::class);
});

it('refuses to start with the gateway but without its URL or API key, or with an unknown sender', function (string $key, ?string $value, string $message): void {
    config([$key => $value]);

    expect(static fn () => app()->call([new OneTimeCodeServiceProvider(app()), 'boot']))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no URL' => ['services.message_gateway.url', null, 'OTP_SENDER=gateway needs MESSAGE_GATEWAY_URL.'],
    'no API key' => ['services.message_gateway.key', '', 'OTP_SENDER=gateway needs MESSAGE_GATEWAY_API_KEY.'],
    'an unknown sender' => ['services.otp.sender', 'pigeon', 'OTP_SENDER must be "log" or "gateway".'],
]);

it('starts with the gateway when both are set, and with the log sender without them', function (): void {
    app()->call([new OneTimeCodeServiceProvider(app()), 'boot']);
    config(['services.otp.sender' => 'log', 'services.message_gateway.url' => null, 'services.message_gateway.key' => null]);
    app()->call([new OneTimeCodeServiceProvider(app()), 'boot']);

    expect(app(OtpSender::class))->toBeInstanceOf(LogOtpSender::class);
});

<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer;

use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\CodeDeliveryThrottled;
use App\Domain\Customer\CodeDeliveryUnavailable;
use App\Domain\Customer\CodePolicy;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\OtpSender;
use App\Domain\Customer\PhoneNumber;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * The production channel of one-time codes: an SMS submitted to message-gateway's
 * `POST /v1/messages` (`OTP_SENDER=gateway`, ADR 0009).
 *
 * The message expires with the code, its `Idempotency-Key` is a hash of the challenge's reference,
 * so a retry never sends a second code, and its metadata names only the purpose. The code is in
 * the message's text and nowhere else: never in a log line or an exception's message.
 */
final readonly class GatewayOtpSender implements OtpSender
{
    /**
     * The metadata's `purpose`, which tells the gateway's operator what the message is for.
     */
    private const string PURPOSE = 'sign_in_code';

    /**
     * Seconds the whole request may take: a customer is waiting for the answer.
     */
    private const int TIMEOUT = 3;

    /**
     * Seconds the connection may take to open.
     */
    private const int CONNECT_TIMEOUT = 2;

    /**
     * Attempts on a connection error, the first included; the same `Idempotency-Key` on each.
     */
    private const int ATTEMPTS = 2;

    /**
     * Milliseconds between two attempts.
     */
    private const int RETRY_DELAY = 100;

    /**
     * The reader of the gateway's answers.
     */
    private GatewayAnswers $answers;

    /**
     * Takes the HTTP client, the translations of the message's text, the log and the settings.
     */
    public function __construct(
        private HttpFactory $http,
        private Translator $translator,
        private LoggerInterface $log,
        private GatewaySettings $settings,
    ) {
        $this->answers = new GatewayAnswers($log);
    }

    /**
     * Returns the `Idempotency-Key` of a challenge: the same for every attempt, and made from the
     * reference alone, never the code.
     */
    public static function idempotencyKey(CodeDelivery $delivery): string
    {
        return hash('sha256', self::PURPOSE.':'.$delivery->reference);
    }

    /**
     * Submits the code as an SMS that expires with it.
     *
     * @throws InvalidCustomerData when the phone opted out, or the gateway refuses it as a recipient.
     * @throws CodeDeliveryThrottled when the gateway answers 429.
     * @throws CodeDeliveryUnavailable when the gateway answers 409 or 5xx, or cannot be reached in time.
     */
    public function send(PhoneNumber $phone, #[SensitiveParameter] string $code, CodeDelivery $delivery): void
    {
        try {
            $response = $this->http->createPendingRequest()
                ->baseUrl($this->settings->url)
                ->withToken($this->settings->apiKey)
                ->withHeaders(['Idempotency-Key' => self::idempotencyKey($delivery)])
                ->acceptJson()
                ->asJson()
                ->timeout(self::TIMEOUT)
                ->connectTimeout(self::CONNECT_TIMEOUT)
                ->retry(self::ATTEMPTS, self::RETRY_DELAY, static fn (Throwable $error): bool => $error instanceof ConnectionException, throw: false)
                ->post('/v1/messages', [
                    'channel' => 'sms',
                    'recipient' => $phone->value,
                    'content' => ['text' => $this->text($code)],
                    // RFC 3339 in UTC, whatever the zone the expiry was computed in.
                    'expires_at' => gmdate('Y-m-d\TH:i:sP', $delivery->expiresAt->getTimestamp()),
                    'metadata' => ['purpose' => self::PURPOSE],
                ]);
        } catch (ConnectionException) {
            // The exception is not passed on: nothing of the request leaves this method.
            $this->log->warning('message-gateway could not be reached; the code was not sent.');

            throw CodeDeliveryUnavailable::after(GatewayAnswers::DEFAULT_RETRY_AFTER);
        }

        $this->answers->settle($response);
    }

    /**
     * The message's text, in the app's language.
     */
    private function text(#[SensitiveParameter] string $code): string
    {
        $text = $this->translator->get('otp.sms', [
            'app' => $this->settings->appName,
            'code' => $code,
            'minutes' => CodePolicy::lifetimeInMinutes(),
        ]);

        return is_string($text) ? $text : throw new RuntimeException('The translation otp.sms is missing.');
    }
}

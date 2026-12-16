<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer;

use App\Domain\Customer\CodeDeliveryThrottled;
use App\Domain\Customer\CodeDeliveryUnavailable;
use App\Domain\Customer\CustomerField;
use App\Domain\Customer\InvalidCustomerData;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The reader of message-gateway's answers to a code's submission, which turns each into the use
 * case's errors (ADR 0009).
 *
 * It sees only the answer, never the request, so nothing it logs or throws can carry the code.
 */
final readonly class GatewayAnswers
{
    /**
     * Seconds a customer is told to wait when the gateway does not say.
     */
    public const int DEFAULT_RETRY_AFTER = 30;

    /**
     * Takes the log, where a failing or misconfigured gateway is written.
     */
    public function __construct(private LoggerInterface $log) {}

    /**
     * Returns when the message was queued; throws otherwise.
     *
     * @throws InvalidCustomerData when the phone opted out (`rejected`), or a 422 names the recipient.
     * @throws CodeDeliveryThrottled when the gateway answers 429, with its `Retry-After`.
     * @throws CodeDeliveryUnavailable when the gateway answers 409 or 5xx, with its `Retry-After`.
     * @throws RuntimeException when the gateway refuses the API key (401, 403) or the request
     *                          itself; the API answers it as `500 internal_error`.
     */
    public function settle(Response $response): void
    {
        if ($response->successful()) {
            if ($response->json('status') === 'rejected') {
                throw $this->unreachable();
            }

            return;
        }

        if ($response->tooManyRequests()) {
            throw CodeDeliveryThrottled::after($this->retryAfter($response));
        }

        if (
            $response->conflict()
            || $response->serverError()
        ) {
            $this->log->warning("message-gateway answered {$response->status()}; the code was not sent.");

            throw CodeDeliveryUnavailable::after($this->retryAfter($response));
        }

        if (
            $response->unprocessableEntity()
            && $this->refusesRecipient($response)
        ) {
            throw $this->unreachable();
        }

        $this->refuse($response);
    }

    /**
     * Logs and throws on an answer that means the platform is wrong, not the phone or the gateway:
     * a refused key is a misconfiguration, anything else a request the gateway cannot take.
     *
     * @throws RuntimeException always.
     */
    private function refuse(Response $response): never
    {
        $status = $response->status();

        if (
            $response->unauthorized()
            || $response->forbidden()
        ) {
            $this->log->error("message-gateway refused the API key ({$status}); check MESSAGE_GATEWAY_URL and MESSAGE_GATEWAY_API_KEY.");

            throw new RuntimeException("message-gateway refused the API key ({$status}).");
        }

        $this->log->error("message-gateway refused the code's message with {$status}.");

        throw new RuntimeException("message-gateway refused the code's message with {$status}.");
    }

    /**
     * The error of a phone that cannot receive codes, answered as the validation error on `phone`.
     */
    private function unreachable(): InvalidCustomerData
    {
        return InvalidCustomerData::of(CustomerField::Phone, 'this phone cannot receive codes');
    }

    /**
     * Tells whether a 422 names the recipient among its invalid fields.
     */
    private function refusesRecipient(Response $response): bool
    {
        $errors = $response->json('errors');

        if (! is_array($errors)) {
            return false;
        }

        return array_any($errors, static fn (mixed $error): bool => is_array($error) && ($error['pointer'] ?? null) === '/recipient');
    }

    /**
     * The seconds the gateway's `Retry-After` asks for, or the default when it gives none in seconds.
     */
    private function retryAfter(Response $response): int
    {
        $header = trim($response->header('Retry-After'));

        return ctype_digit($header) ? (int) $header : self::DEFAULT_RETRY_AFTER;
    }
}

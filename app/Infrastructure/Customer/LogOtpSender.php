<?php

declare(strict_types=1);

namespace App\Infrastructure\Customer;

use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\OtpSender;
use App\Domain\Customer\PhoneNumber;
use DateTimeInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/**
 * The development double of an SMS gateway, which writes the code to the log where the developer
 * reads it (`OTP_SENDER=log`, the default); production sends it through message-gateway
 * ({@see GatewayOtpSender}).
 */
final readonly class LogOtpSender implements OtpSender
{
    /**
     * Takes the log.
     */
    public function __construct(private LoggerInterface $log) {}

    /**
     * Writes the code and its expiry to the log.
     */
    public function send(PhoneNumber $phone, #[SensitiveParameter] string $code, CodeDelivery $delivery): void
    {
        $this->log->info("One-time code for {$phone->value}: {$code} (expires at {$delivery->expiresAt->format(DateTimeInterface::RFC3339)})");
    }
}

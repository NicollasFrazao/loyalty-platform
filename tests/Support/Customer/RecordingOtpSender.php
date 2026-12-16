<?php

declare(strict_types=1);

namespace Tests\Support\Customer;

use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\OtpSender;
use App\Domain\Customer\PhoneNumber;
use LogicException;
use SensitiveParameter;

/**
 * A sender that keeps the codes it is asked to send, so a test can type the one a phone received.
 */
final class RecordingOtpSender implements OtpSender
{
    /**
     * The last code sent to each phone.
     *
     * @var array<string, string>
     */
    private array $sent = [];

    /**
     * The last delivery of each phone: its challenge's reference and its expiry.
     *
     * @var array<string, CodeDelivery>
     */
    private array $deliveries = [];

    /**
     * Keeps the code and its delivery.
     */
    public function send(PhoneNumber $phone, #[SensitiveParameter] string $code, CodeDelivery $delivery): void
    {
        $this->sent[$phone->value] = $code;
        $this->deliveries[$phone->value] = $delivery;
    }

    /**
     * Returns the last code the phone received, the phone typed in any form.
     *
     * @throws LogicException when it received none.
     * @throws InvalidCustomerData when the phone is refused.
     */
    public function codeFor(string $phone): string
    {
        return $this->sent[PhoneNumber::from($phone)->value] ?? throw new LogicException("No code was sent to {$phone}.");
    }

    /**
     * Returns the delivery of the last code the phone received.
     *
     * @throws LogicException when it received none.
     * @throws InvalidCustomerData when the phone is refused.
     */
    public function deliveryFor(string $phone): CodeDelivery
    {
        return $this->deliveries[PhoneNumber::from($phone)->value] ?? throw new LogicException("No code was sent to {$phone}.");
    }
}

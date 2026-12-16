<?php

declare(strict_types=1);

namespace Tests\Support\Customer;

use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\CodeDeliveryThrottled;
use App\Domain\Customer\CodeDeliveryUnavailable;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\OtpSender;
use App\Domain\Customer\PhoneNumber;
use SensitiveParameter;

/**
 * A sender whose channel refuses every code with the error it is given, as a gateway that is down,
 * throttling or refusing the phone would.
 */
final readonly class FailingOtpSender implements OtpSender
{
    /**
     * Takes the error every send throws.
     */
    public function __construct(private InvalidCustomerData|CodeDeliveryThrottled|CodeDeliveryUnavailable $error) {}

    /**
     * Throws the error; nothing is sent.
     *
     * @throws InvalidCustomerData when it was given that error.
     * @throws CodeDeliveryThrottled when it was given that error.
     * @throws CodeDeliveryUnavailable when it was given that error.
     */
    public function send(PhoneNumber $phone, #[SensitiveParameter] string $code, CodeDelivery $delivery): void
    {
        throw $this->error;
    }
}

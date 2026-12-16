<?php

declare(strict_types=1);

namespace App\Application\Customer;

use App\Domain\Customer\CodeChallenges;
use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\CodeDeliveryThrottled;
use App\Domain\Customer\CodeDeliveryUnavailable;
use App\Domain\Customer\CodePolicy;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\OneTimeCodes;
use App\Domain\Customer\OtpSender;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Customer\TooManyCodes;
use App\Domain\Shared\Clock;

/**
 * The use case that sends a one-time code to a phone, to sign up or sign in, within the policy's
 * limit.
 *
 * The code is sent before its challenge is kept: a code the channel did not take is never kept, so
 * it does not count against the phone's limit (ADR 0009).
 */
final readonly class RequestCode
{
    /**
     * Takes the challenges, the codes, the sender and the clock.
     */
    public function __construct(
        private CodeChallenges $challenges,
        private OneTimeCodes $codes,
        private OtpSender $sender,
        private Clock $clock,
    ) {}

    /**
     * Sends a new code, then keeps its hash.
     *
     * @throws InvalidCustomerData when the phone is not an international mobile number, or cannot
     *                             receive codes.
     * @throws TooManyCodes when the phone received the most codes the window allows.
     * @throws CodeDeliveryThrottled when the channel refuses more codes for now; nothing is kept.
     * @throws CodeDeliveryUnavailable when the channel cannot be reached or fails; nothing is kept.
     */
    public function handle(string $phone): void
    {
        $number = PhoneNumber::from($phone);
        $now = $this->clock->now();

        if ($this->challenges->countSince($number, CodePolicy::windowStart($now)) >= CodePolicy::MAX_CODES) {
            throw TooManyCodes::create();
        }

        $issued = $this->codes->issue();
        $this->sender->send($number, $issued->code, new CodeDelivery($issued->reference, CodePolicy::expiryOf($now)));
        $this->challenges->open($number, $issued->hash, $now);
    }
}

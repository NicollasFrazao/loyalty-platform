<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use DateTimeImmutable;

/**
 * What a sender needs to deliver a one-time code besides its digits: the reference of the code's
 * challenge, the same for every attempt to deliver it, and the moment the code stops working.
 */
final readonly class CodeDelivery
{
    /**
     * Pairs the challenge's reference with the code's expiry.
     *
     * @param  string  $reference  An opaque, random name of the challenge; never derived from the code.
     * @param  DateTimeImmutable  $expiresAt  When the code stops working ({@see CodePolicy::expiryOf()}).
     */
    public function __construct(
        public string $reference,
        public DateTimeImmutable $expiresAt,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Application\Wallet;

use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\Money;
use App\Domain\Wallet\PurchaseReference;

/**
 * A purchase as a staff member records it at the counter: the customer's phone, the company's
 * reference for the purchase and the amount paid.
 */
final readonly class PurchaseInput
{
    /**
     * Takes the phone, the reference and the amount, already read from what was typed.
     */
    public function __construct(
        public PhoneNumber $phone,
        public PurchaseReference $reference,
        public Money $amount,
    ) {}
}

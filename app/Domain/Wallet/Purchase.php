<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;

/**
 * What a customer bought at a company, as a staff member records it: who, where, the company's
 * reference for it and the amount paid.
 */
final readonly class Purchase
{
    /**
     * Holds a checked purchase; use {@see Purchase::of()} to build one.
     */
    private function __construct(
        public CompanyId $company,
        public CustomerId $customer,
        public PurchaseReference $reference,
        public Money $amount,
    ) {}

    /**
     * Builds the purchase, once it cost something.
     *
     * @throws InvalidPurchase when the amount is zero.
     */
    public static function of(CompanyId $company, CustomerId $customer, PurchaseReference $reference, Money $amount): self
    {
        if ($amount->cents === 0) {
            throw InvalidPurchase::of(PurchaseField::Amount, 'a purchase costs at least one cent');
        }

        return new self($company, $customer, $reference, $amount);
    }

    /**
     * Tells whether the other purchase is this one sent again: the same company, customer, reference
     * and amount.
     */
    public function isSameAs(self $other): bool
    {
        return $this->company->value === $other->company->value
            && $this->customer->value === $other->customer->value
            && $this->reference->value === $other->reference->value
            && $this->amount->cents === $other->amount->cents;
    }
}

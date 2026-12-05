<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;

/**
 * A customer's progress at one company, from which their level is computed: the check-ins that
 * counted and what they spent.
 */
final readonly class Standing
{
    /**
     * Describes the progress.
     *
     * @param  int  $checkIns  Confirmed check-ins.
     */
    public function __construct(
        public CustomerId $customer,
        public CompanyId $company,
        public int $checkIns,
        public Money $spent,
    ) {}

    /**
     * The progress of a customer who has not checked in or spent anything at the company yet.
     */
    public static function fresh(CustomerId $customer, CompanyId $company): self
    {
        return new self($customer, $company, 0, Money::zero());
    }

    /**
     * The same progress with one more confirmed check-in.
     */
    public function afterCheckIn(): self
    {
        return new self($this->customer, $this->company, $this->checkIns + 1, $this->spent);
    }

    /**
     * The same progress with the amount spent added.
     */
    public function afterSpending(Money $amount): self
    {
        return new self($this->customer, $this->company, $this->checkIns, $this->spent->plus($amount));
    }

    /**
     * The number the company's thresholds are compared with: check-ins, or cents spent.
     */
    public function measuredBy(LevelBasis $basis): int
    {
        return match ($basis) {
            LevelBasis::CheckIns => $this->checkIns,
            LevelBasis::Spend => $this->spent->cents,
        };
    }
}

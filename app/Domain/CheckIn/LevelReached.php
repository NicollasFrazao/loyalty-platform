<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainEvent;
use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;

/**
 * The domain event of a customer climbing to a higher level at a company, with its cashback.
 */
final readonly class LevelReached implements DomainEvent
{
    /**
     * Takes the customer, the company, the level reached and when it was reached.
     */
    public function __construct(
        public CustomerId $customer,
        public CompanyId $company,
        public Level $level,
        public DateTimeImmutable $at,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainEvent;
use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;

/**
 * A customer climbed to a higher level at a company, with its cashback (domain event).
 */
final readonly class LevelReached implements DomainEvent
{
    /**
     * Describes the event.
     */
    public function __construct(
        public CustomerId $customer,
        public CompanyId $company,
        public Level $level,
        public DateTimeImmutable $at,
    ) {}
}

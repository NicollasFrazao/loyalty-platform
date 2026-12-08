<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;

/**
 * A customer saying they are at a company: who, where and when, before the rules decide on it.
 */
final readonly class Visit
{
    /**
     * Takes who visited, where and when; the location is null when the app did not send one.
     */
    public function __construct(
        public CustomerId $customer,
        public CompanyId $company,
        public DateTimeImmutable $at,
        public ?Coordinates $location = null,
    ) {}
}

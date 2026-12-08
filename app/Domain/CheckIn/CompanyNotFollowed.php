<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainError;
use App\Domain\Tenancy\CompanyId;

/**
 * The error raised when a customer tries to check in at a company they do not follow; a customer
 * earns only at the companies they follow.
 */
final class CompanyNotFollowed extends DomainError
{
    /**
     * Builds the error for the customer and the company they do not follow.
     */
    public static function by(CustomerId $customer, CompanyId $company): self
    {
        return new self("Customer {$customer->value} does not follow company {$company->value}.");
    }
}

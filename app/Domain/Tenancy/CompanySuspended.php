<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a suspended company is asked to do business.
 */
final class CompanySuspended extends DomainError
{
    /**
     * Builds the error for the suspended company.
     */
    public static function withId(CompanyId $company): self
    {
        return new self("Company {$company->value} is suspended.");
    }
}

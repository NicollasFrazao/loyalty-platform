<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when no company has the id asked for.
 */
final class CompanyNotFound extends DomainError
{
    /**
     * Builds the error for the company id that matched nothing.
     */
    public static function withId(CompanyId $company): self
    {
        return new self("No company has the id {$company->value}.");
    }
}

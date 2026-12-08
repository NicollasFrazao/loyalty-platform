<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when the company already has as many staff members as its plan allows.
 */
final class StaffLimitReached extends DomainError
{
    /**
     * Builds the error for the plan whose staff limit was reached.
     */
    public static function of(Plan $plan): self
    {
        return new self("The {$plan->value} plan allows {$plan->staffLimit()} staff members.");
    }
}

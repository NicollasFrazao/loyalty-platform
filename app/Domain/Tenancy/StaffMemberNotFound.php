<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when the staff member does not exist or is not assigned to the company: the two
 * are the same answer, so a company cannot learn who works elsewhere.
 */
final class StaffMemberNotFound extends DomainError
{
    /**
     * Builds the error for the staff member id that matched no one in the company.
     */
    public static function withId(StaffMemberId $id): self
    {
        return new self("No staff member of this company has the id {$id->value}.");
    }
}

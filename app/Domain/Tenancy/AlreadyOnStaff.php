<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when the staff member is already assigned to the company.
 */
final class AlreadyOnStaff extends DomainError
{
    /**
     * Builds the error for the member and the company that already share an assignment.
     */
    public static function at(CompanyId $company, StaffMemberId $member): self
    {
        return new self("The staff member {$member->value} is already on the staff of the company {$company->value}.");
    }
}

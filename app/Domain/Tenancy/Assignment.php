<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * A staff member's place at one company, with the role they have there; a person has at most one
 * per company.
 */
final readonly class Assignment
{
    /**
     * Takes the staff member, the company and the role they have there.
     */
    public function __construct(
        public StaffMember $member,
        public CompanyId $company,
        public Role $role,
    ) {}
}

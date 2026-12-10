<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * A person about to get a staff account, with the hash of their password and their first
 * assignment: the company and the role there.
 */
final readonly class NewStaffMember
{
    /**
     * Takes the company, the profile, the role and the password's hash of the member to add.
     */
    public function __construct(
        public CompanyId $company,
        public StaffProfile $profile,
        public Role $role,
        public HashedPassword $password,
    ) {}
}

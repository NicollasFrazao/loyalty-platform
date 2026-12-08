<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * A staff member about to be added to a company, with the hash of their password.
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

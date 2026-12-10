<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * A person who uses the back office: one account and one sign-in, whatever the companies they are
 * assigned to.
 */
final readonly class StaffMember
{
    /**
     * Takes the staff member's id and profile.
     */
    public function __construct(
        public StaffMemberId $id,
        public StaffProfile $profile,
    ) {}
}

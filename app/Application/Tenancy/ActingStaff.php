<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\NotAllowed;

/**
 * The signed-in staff member at one company, through their assignment there: the scope every
 * back-office use case runs in.
 *
 * It is built only by {@see IdentifyStaff}, from the session's member and a company they are
 * assigned to, so a use case cannot be pointed at a company the person is not on.
 */
final readonly class ActingStaff
{
    /**
     * Pairs the assignment with its company.
     */
    public function __construct(
        public Assignment $assignment,
        public Company $company,
    ) {}

    /**
     * Passes when the role at the company may add and remove staff members.
     *
     * @throws NotAllowed when it may not.
     */
    public function ensureCanManageStaff(): void
    {
        if (! $this->assignment->role->canManageStaff()) {
            throw NotAllowed::forRole($this->assignment->role, 'manage the staff');
        }
    }

    /**
     * Passes when the role at the company may enable and disable modules.
     *
     * @throws NotAllowed when it may not.
     */
    public function ensureCanConfigure(): void
    {
        if (! $this->assignment->role->canConfigure()) {
            throw NotAllowed::forRole($this->assignment->role, 'configure the modules');
        }
    }
}

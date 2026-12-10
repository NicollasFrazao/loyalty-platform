<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffRepository;

/**
 * The use case that changes a staff member's role at the company the acting staff member acts at;
 * only owners may, and an owner always remains, even when an owner changes their own role.
 *
 * Only the assignment at this company changes: the person's roles at their other companies stay.
 */
final readonly class ChangeStaffRole
{
    /**
     * Takes the staff.
     */
    public function __construct(private StaffRepository $staff) {}

    /**
     * Gives the staff member the role at the company.
     *
     * @throws NotAllowed when the role cannot manage the staff, or the company would be left without
     *                    an owner.
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function handle(ActingStaff $acting, StaffMemberId $id, Role $role): void
    {
        $acting->ensureCanManageStaff();

        $company = $acting->company->id;
        $this->staff->get($company, $id);
        $this->staff->forCompany($company)->ensureOwnerRemainsAs($id, $role);
        $this->staff->changeRole($company, $id, $role);
    }
}

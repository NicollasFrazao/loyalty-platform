<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffRepository;

/**
 * The use case that takes a staff member off the staff of the company the acting staff member acts
 * at; only owners may, nobody removes themselves, and an owner always remains.
 *
 * Only the assignment goes: the person keeps their account and their other companies.
 */
final readonly class RemoveStaffMember
{
    /**
     * Takes the staff.
     */
    public function __construct(private StaffRepository $staff) {}

    /**
     * Removes the staff member's assignment to the company.
     *
     * @throws NotAllowed when the role cannot manage the staff, the member is the acting one, or the
     *                    company would be left without an owner.
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function handle(ActingStaff $acting, StaffMemberId $id): void
    {
        $acting->ensureCanManageStaff();

        if ($id->value === $acting->assignment->member->id->value) {
            throw NotAllowed::removingYourself();
        }

        $company = $acting->company->id;
        $this->staff->get($company, $id);
        $this->staff->forCompany($company)->ensureOwnerRemainsWithout($id);
        $this->staff->remove($company, $id);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * The staff members and their assignments to companies (port; implemented in Infrastructure).
 *
 * Every method that reads or changes a company's staff takes the company: a person who is not
 * assigned to it is not found.
 */
interface StaffRepository
{
    /**
     * Returns the company's staff, by name.
     */
    public function forCompany(CompanyId $company): CompanyStaff;

    /**
     * Returns the assignment of the staff member to the company.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function get(CompanyId $company, StaffMemberId $member): Assignment;

    /**
     * Lists the assignments of the staff member, one per company, by company id; none when the
     * member has no assignment or does not exist.
     *
     * @return list<Assignment>
     */
    public function assignmentsOf(StaffMemberId $member): array;

    /**
     * Opens the account of a new staff member, with their first assignment, at once.
     *
     * @throws EmailTaken when an account with the address appeared since it was looked up.
     */
    public function add(NewStaffMember $member): StaffMemberId;

    /**
     * Assigns an existing staff member to one more company, with the role.
     *
     * @throws AlreadyOnStaff when the member is already on the company's staff.
     */
    public function assign(CompanyId $company, StaffMemberId $member, Role $role): void;

    /**
     * Gives the staff member the role at the company; their roles at other companies stay.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function changeRole(CompanyId $company, StaffMemberId $member, Role $role): void;

    /**
     * Removes the staff member's assignment to the company; the account and the other assignments
     * stay.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function remove(CompanyId $company, StaffMemberId $member): void;

    /**
     * Finds the staff member who signs in with the address, with their password's hash: the one
     * lookup that is not inside a company, since one account signs in to all of them.
     */
    public function credentialsFor(EmailAddress $email): ?StaffCredentials;
}

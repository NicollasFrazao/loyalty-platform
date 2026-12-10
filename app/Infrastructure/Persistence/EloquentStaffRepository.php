<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\AlreadyOnStaff;
use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyStaff;
use App\Domain\Tenancy\EmailAddress;
use App\Domain\Tenancy\EmailTaken;
use App\Domain\Tenancy\NewStaffMember;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffCredentials;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffRepository;

/**
 * Staff accounts kept in the framework's `users` table ({@see StaffRows}, {@see NewAccountRows}) and
 * their assignments in `company_staff` ({@see AssignmentRows}); every query of a company's staff is
 * limited to the company's assignments.
 *
 * A row that holds a value no form writes raises `UnexpectedValueException` from any read.
 */
final readonly class EloquentStaffRepository implements StaffRepository
{
    /**
     * Takes the writer of new accounts.
     */
    public function __construct(private NewAccountRows $accounts) {}

    /**
     * Returns the company's staff, by name.
     *
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public function forCompany(CompanyId $company): CompanyStaff
    {
        return new CompanyStaff(...AssignmentRows::ofCompany($company));
    }

    /**
     * Returns the assignment of the staff member to the company.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public function get(CompanyId $company, StaffMemberId $member): Assignment
    {
        return AssignmentRows::find($company, $member) ?? throw StaffMemberNotFound::withId($member);
    }

    /**
     * Lists the staff member's assignments, by company id.
     *
     * @return list<Assignment>
     *
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public function assignmentsOf(StaffMemberId $member): array
    {
        return AssignmentRows::ofMember($member);
    }

    /**
     * Writes the staff member's row and their first assignment, in one transaction.
     *
     * @throws EmailTaken when the unique index finds the address taken.
     * @throws InvalidIdentifier when the table gives a key that is not positive, which it never does.
     */
    public function add(NewStaffMember $member): StaffMemberId
    {
        return $this->accounts->open($member);
    }

    /**
     * Writes the assignment's row.
     *
     * @throws AlreadyOnStaff when the unique index finds the pair taken.
     */
    public function assign(CompanyId $company, StaffMemberId $member, Role $role): void
    {
        AssignmentRows::assign($company, $member, $role);
    }

    /**
     * Writes the role on the assignment's row; the member's other assignments stay.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function changeRole(CompanyId $company, StaffMemberId $member, Role $role): void
    {
        if (! AssignmentRows::changeRole($company, $member, $role)) {
            throw StaffMemberNotFound::withId($member);
        }
    }

    /**
     * Deletes the assignment's row; the account and the other assignments stay.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function remove(CompanyId $company, StaffMemberId $member): void
    {
        if (! AssignmentRows::delete($company, $member)) {
            throw StaffMemberNotFound::withId($member);
        }
    }

    /**
     * Finds the staff member who signs in with the address, with their hash.
     *
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public function credentialsFor(EmailAddress $email): ?StaffCredentials
    {
        return StaffRows::credentialsFor($email);
    }
}

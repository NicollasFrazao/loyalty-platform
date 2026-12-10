<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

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
use App\Domain\Tenancy\StaffMember;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffRepository;
use LogicException;

/**
 * An in-memory store of staff accounts, numbered from 1, with their password hashes and their
 * assignments.
 */
final class InMemoryStaffRepository implements StaffRepository
{
    /**
     * The accounts with their hashes, keyed by id.
     *
     * @var array<int, StaffCredentials>
     */
    private array $accounts = [];

    /**
     * The roles of the assignments, keyed by company id and then by member id.
     *
     * @var array<int, array<int, Role>>
     */
    private array $roles = [];

    /**
     * Returns the company's staff, by name.
     */
    public function forCompany(CompanyId $company): CompanyStaff
    {
        $assignments = [];

        foreach ($this->roles[$company->value] ?? [] as $member => $role) {
            $assignments[] = new Assignment($this->member($member), $company, $role);
        }

        usort($assignments, static fn (Assignment $a, Assignment $b): int => [$a->member->profile->name->value, $a->member->id->value]
            <=> [$b->member->profile->name->value, $b->member->id->value]);

        return new CompanyStaff(...$assignments);
    }

    /**
     * Returns the assignment of the staff member to the company.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function get(CompanyId $company, StaffMemberId $member): Assignment
    {
        $role = $this->roles[$company->value][$member->value] ?? throw StaffMemberNotFound::withId($member);

        return new Assignment($this->member($member->value), $company, $role);
    }

    /**
     * Lists the staff member's assignments, by company id.
     *
     * @return list<Assignment>
     *
     * @throws InvalidIdentifier when a company id kept is not positive, which none is.
     */
    public function assignmentsOf(StaffMemberId $member): array
    {
        $assignments = [];
        ksort($this->roles);

        foreach ($this->roles as $company => $roles) {
            if (! isset($roles[$member->value])) {
                continue;
            }

            $assignments[] = new Assignment($this->member($member->value), new CompanyId($company), $roles[$member->value]);
        }

        return $assignments;
    }

    /**
     * Opens the account under the next id, with its first assignment.
     *
     * @throws EmailTaken when someone signs in with the address.
     * @throws InvalidIdentifier when the next id is not positive, which it never is.
     */
    public function add(NewStaffMember $member): StaffMemberId
    {
        if ($this->credentialsFor($member->profile->email) instanceof StaffCredentials) {
            throw EmailTaken::create();
        }

        $id = new StaffMemberId(count($this->accounts) + 1);
        $this->accounts[$id->value] = new StaffCredentials(new StaffMember($id, $member->profile), $member->password);
        $this->roles[$member->company->value][$id->value] = $member->role;

        return $id;
    }

    /**
     * Assigns the existing staff member to the company.
     *
     * @throws AlreadyOnStaff when the member is already on the company's staff.
     * @throws LogicException when the member has no account, which the use cases never ask.
     */
    public function assign(CompanyId $company, StaffMemberId $member, Role $role): void
    {
        $this->member($member->value);

        if (isset($this->roles[$company->value][$member->value])) {
            throw AlreadyOnStaff::at($company, $member);
        }

        $this->roles[$company->value][$member->value] = $role;
    }

    /**
     * Gives the member the role at the company; the other assignments stay.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function changeRole(CompanyId $company, StaffMemberId $member, Role $role): void
    {
        $this->get($company, $member);
        $this->roles[$company->value][$member->value] = $role;
    }

    /**
     * Removes the assignment; the account and the other assignments stay.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     */
    public function remove(CompanyId $company, StaffMemberId $member): void
    {
        $this->get($company, $member);
        unset($this->roles[$company->value][$member->value]);
    }

    /**
     * Finds the staff member who signs in with the address.
     */
    public function credentialsFor(EmailAddress $email): ?StaffCredentials
    {
        foreach ($this->accounts as $credentials) {
            if ($credentials->member->profile->email->value === $email->value) {
                return $credentials;
            }
        }

        return null;
    }

    /**
     * The staff member of the account with the id.
     *
     * @throws LogicException when no account has the id, which an assignment never points to.
     */
    private function member(int $id): StaffMember
    {
        return ($this->accounts[$id] ?? throw new LogicException("No account has the id {$id}."))->member;
    }
}

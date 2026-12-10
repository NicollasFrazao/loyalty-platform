<?php

declare(strict_types=1);

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyStaff;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffLimitReached;
use App\Domain\Tenancy\StaffMember;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffProfile;

/**
 * Builds the assignment of staff member `$id` to company 1 with the role.
 *
 * @throws InvalidIdentifier when the id is not positive.
 * @throws InvalidStaffData when the generated profile is refused, which it never is.
 */
function assignment(int $id, Role $role): Assignment
{
    return new Assignment(new StaffMember(new StaffMemberId($id), StaffProfile::from("Member {$id}", "member{$id}@corner.example")), new CompanyId(1), $role);
}

it('makes room for staff members up to the plan\'s limit, counted in the company only', function (): void {
    $two = new CompanyStaff(assignment(1, Role::Owner), assignment(2, Role::Operator));
    $three = new CompanyStaff(assignment(1, Role::Owner), assignment(2, Role::Operator), assignment(3, Role::Manager));

    $two->ensureRoomFor(Plan::Starter);
    $three->ensureRoomFor(Plan::Growth);

    expect(static fn () => $three->ensureRoomFor(Plan::Starter))->toThrow(StaffLimitReached::class, 'The starter plan allows 3 staff members.')
        ->and($three->assignments)->toHaveCount(3);
});

it('keeps an owner on the staff whoever leaves', function (): void {
    $oneOwner = new CompanyStaff(assignment(1, Role::Owner), assignment(2, Role::Manager));
    $twoOwners = new CompanyStaff(assignment(1, Role::Owner), assignment(2, Role::Owner));

    $oneOwner->ensureOwnerRemainsWithout(new StaffMemberId(2));
    $twoOwners->ensureOwnerRemainsWithout(new StaffMemberId(1));

    expect(static fn () => $oneOwner->ensureOwnerRemainsWithout(new StaffMemberId(1)))->toThrow(NotAllowed::class, 'A company keeps at least one owner.')
        ->and(static fn () => new CompanyStaff(assignment(2, Role::Manager))->ensureOwnerRemainsWithout(new StaffMemberId(9)))
        ->toThrow(NotAllowed::class);
});

it('keeps an owner on the staff whoever changes role', function (): void {
    $oneOwner = new CompanyStaff(assignment(1, Role::Owner), assignment(2, Role::Manager));
    $twoOwners = new CompanyStaff(assignment(1, Role::Owner), assignment(2, Role::Owner));

    $oneOwner->ensureOwnerRemainsAs(new StaffMemberId(1), Role::Owner);
    $oneOwner->ensureOwnerRemainsAs(new StaffMemberId(2), Role::Operator);
    $oneOwner->ensureOwnerRemainsAs(new StaffMemberId(2), Role::Owner);
    $twoOwners->ensureOwnerRemainsAs(new StaffMemberId(1), Role::Manager);

    expect(static fn () => $oneOwner->ensureOwnerRemainsAs(new StaffMemberId(1), Role::Manager))->toThrow(NotAllowed::class, 'A company keeps at least one owner.')
        ->and(static fn () => $oneOwner->ensureOwnerRemainsAs(new StaffMemberId(1), Role::Operator))->toThrow(NotAllowed::class);
});

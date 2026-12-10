<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * The assignments of one company, by name: the rules that look at its whole staff.
 */
final readonly class CompanyStaff
{
    /**
     * The company's assignments, by the member's name.
     *
     * @var list<Assignment>
     */
    public array $assignments;

    /**
     * Takes the company's assignments, in the order to list them.
     */
    public function __construct(Assignment ...$assignments)
    {
        $this->assignments = array_values($assignments);
    }

    /**
     * Passes when the plan allows one more staff member.
     *
     * @throws StaffLimitReached when the staff is as large as the plan allows.
     */
    public function ensureRoomFor(Plan $plan): void
    {
        if (count($this->assignments) >= $plan->staffLimit()) {
            throw StaffLimitReached::of($plan);
        }
    }

    /**
     * Passes when an owner is still on the staff once the member leaves it.
     *
     * @throws NotAllowed when the member is the only owner, or no owner is on the staff.
     */
    public function ensureOwnerRemainsWithout(StaffMemberId $leaving): void
    {
        foreach ($this->assignments as $assignment) {
            if (
                $assignment->role === Role::Owner
                && $assignment->member->id->value !== $leaving->value
            ) {
                return;
            }
        }

        throw NotAllowed::leavingNoOwner();
    }

    /**
     * Passes when an owner is still on the staff once the member holds the role.
     *
     * @throws NotAllowed when the member is the only owner and the role is not owner, or no owner is
     *                    on the staff.
     */
    public function ensureOwnerRemainsAs(StaffMemberId $member, Role $role): void
    {
        if ($role === Role::Owner) {
            return;
        }

        $this->ensureOwnerRemainsWithout($member);
    }
}

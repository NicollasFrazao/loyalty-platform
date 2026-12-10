<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a staff member asks for something their role does not allow, or that would
 * leave the company without an owner.
 */
final class NotAllowed extends DomainError
{
    /**
     * Builds the error for a role that cannot do the action.
     */
    public static function forRole(Role $role, string $action): self
    {
        return new self("A staff member with the {$role->value} role cannot {$action}.");
    }

    /**
     * Builds the error for a staff member removing themselves, which would leave the company to the
     * others.
     */
    public static function removingYourself(): self
    {
        return new self('A staff member cannot remove themselves.');
    }

    /**
     * Builds the error for a removal or a change of role that would leave the company without an
     * owner.
     */
    public static function leavingNoOwner(): self
    {
        return new self('A company keeps at least one owner.');
    }
}

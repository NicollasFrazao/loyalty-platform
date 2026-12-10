<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * The part a staff member plays at one company, set by their assignment there: an operator serves
 * customers, a manager also configures the modules, an owner also manages the staff.
 */
enum Role: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Operator = 'operator';

    /**
     * Tells whether the role may add and remove staff members.
     */
    public function canManageStaff(): bool
    {
        return $this === self::Owner;
    }

    /**
     * Tells whether the role may enable and disable modules.
     */
    public function canConfigure(): bool
    {
        return $this !== self::Operator;
    }
}

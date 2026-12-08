<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * The party that confirms a company's check-ins: nobody (they count at once) or a staff member at
 * the counter.
 */
enum Confirmation: string
{
    case Automatic = 'automatic';
    case ByStaff = 'by_staff';
}

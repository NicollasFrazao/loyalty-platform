<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * The stage a check-in is at: waiting for a staff member, counted, or turned down.
 */
enum CheckInStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
}

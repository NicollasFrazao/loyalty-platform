<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainError;

/**
 * A staff member answered a check-in that was not waiting for an answer.
 */
final class CheckInAlreadyReviewed extends DomainError
{
    /**
     * The error for the check-in and the status it already has.
     */
    public static function withId(CheckInId $checkIn, CheckInStatus $status): self
    {
        return new self("Check-in {$checkIn->value} is already {$status->value}.");
    }
}

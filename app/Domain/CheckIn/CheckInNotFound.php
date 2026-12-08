<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainError;

/**
 * The error raised when no check-in of the company has the id asked for.
 */
final class CheckInNotFound extends DomainError
{
    /**
     * Builds the error for the check-in id that matched nothing.
     */
    public static function withId(CheckInId $checkIn): self
    {
        return new self("No check-in has the id {$checkIn->value}.");
    }
}

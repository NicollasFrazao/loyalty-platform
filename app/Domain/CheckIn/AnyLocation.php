<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * The location policy of a company with no geofence: a check-in is accepted from anywhere.
 */
final readonly class AnyLocation implements LocationPolicy
{
    /**
     * Accepts a check-in from anywhere, with or without a location.
     */
    public function ensureAllows(?Coordinates $location): void
    {
        // A company without a geofence relies on the cooldown and on its staff, not on where the phone is.
    }
}

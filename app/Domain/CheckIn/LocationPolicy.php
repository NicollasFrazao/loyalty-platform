<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * The rule of where a company accepts check-ins from, the pluggable part of the check-in rules.
 */
interface LocationPolicy
{
    /**
     * Passes when a check-in sent from the location is accepted.
     *
     * @param  Coordinates|null  $location  Where the phone was; null when the app sent no location.
     *
     * @throws OutsideGeofence when the check-in was not sent from where the company accepts.
     */
    public function ensureAllows(?Coordinates $location): void;
}

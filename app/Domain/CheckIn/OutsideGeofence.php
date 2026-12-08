<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a check-in is refused because it was not sent from the company's premises.
 */
final class OutsideGeofence extends DomainError
{
    /**
     * Builds the error for a company that asks for a location when the app sent none.
     */
    public static function locationMissing(): self
    {
        return new self('This company accepts check-ins only with the location of the phone.');
    }

    /**
     * Builds the error for a phone that was too far from the company.
     *
     * @param  float  $distance  How far the phone was, in meters.
     * @param  int  $radius  How far the company accepts, in meters.
     */
    public static function tooFar(float $distance, int $radius): self
    {
        return new self(sprintf(
            'The check-in was sent %d meters from the company, which accepts up to %d meters.',
            (int) round($distance),
            $radius,
        ));
    }
}

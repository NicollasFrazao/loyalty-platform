<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * The location policy of a company that accepts check-ins only within a circle around its premises.
 */
final readonly class Geofence implements LocationPolicy
{
    /**
     * The smallest radius accepted, in meters: below it a phone's location error alone refuses a
     * customer standing at the counter.
     */
    public const int MIN_RADIUS_METERS = 20;

    /**
     * The largest radius accepted, in meters: beyond it the fence no longer says the customer came.
     */
    public const int MAX_RADIUS_METERS = 5_000;

    /**
     * Draws the circle.
     *
     * @param  int  $radiusMeters  From MIN_RADIUS_METERS to MAX_RADIUS_METERS.
     *
     * @throws InvalidCheckInRules when the radius is outside its range.
     */
    public function __construct(
        public Coordinates $center,
        public int $radiusMeters,
    ) {
        if (
            $radiusMeters < self::MIN_RADIUS_METERS
            || $radiusMeters > self::MAX_RADIUS_METERS
        ) {
            throw InvalidCheckInRules::outOfRange('geofence radius in meters', $radiusMeters, self::MIN_RADIUS_METERS, self::MAX_RADIUS_METERS);
        }
    }

    /**
     * Passes when the phone was inside the circle.
     *
     * @throws OutsideGeofence when the app sent no location, or one outside the circle.
     */
    public function ensureAllows(?Coordinates $location): void
    {
        if (! $location instanceof Coordinates) {
            throw OutsideGeofence::locationMissing();
        }

        $distance = $this->center->distanceTo($location);

        if ($distance > $this->radiusMeters) {
            throw OutsideGeofence::tooFar($distance, $this->radiusMeters);
        }
    }
}

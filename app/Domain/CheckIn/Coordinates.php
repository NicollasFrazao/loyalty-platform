<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * A point on Earth in decimal degrees, as a phone's location service gives it.
 */
final readonly class Coordinates
{
    /**
     * The mean diameter of the Earth, in meters (twice the mean radius of 6,371 km the haversine
     * formula is usually given with).
     */
    private const float EARTH_DIAMETER_METERS = 12_742_000.0;

    /**
     * The factor that halves an angle: the haversine of an angle is the square of the sine of half
     * of it.
     */
    private const float HALF = 0.5;

    /**
     * The largest haversine there is, which rounding may push a hair above, outside asin's domain.
     */
    private const float MAX_HAVERSINE = 1.0;

    /**
     * The furthest a latitude reaches north or south, in degrees.
     */
    private const float MAX_LATITUDE = 90.0;

    /**
     * The furthest a longitude reaches east or west, in degrees.
     */
    private const float MAX_LONGITUDE = 180.0;

    /**
     * Takes a point's latitude and longitude, refusing a degree outside its range.
     *
     * @param  float  $latitude  Degrees north (negative south), from -90 to 90.
     * @param  float  $longitude  Degrees east (negative west), from -180 to 180.
     *
     * @throws InvalidCheckInRules when a degree is outside its range.
     */
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if (abs($latitude) > self::MAX_LATITUDE) {
            throw InvalidCheckInRules::outOfRange('latitude', $latitude, (int) -self::MAX_LATITUDE, (int) self::MAX_LATITUDE);
        }

        if (abs($longitude) > self::MAX_LONGITUDE) {
            throw InvalidCheckInRules::outOfRange('longitude', $longitude, (int) -self::MAX_LONGITUDE, (int) self::MAX_LONGITUDE);
        }
    }

    /**
     * Measures how far the other point is along the surface, in meters (the haversine formula,
     * within a few meters at the scale of a shop).
     */
    public function distanceTo(self $other): float
    {
        $fromLatitude = deg2rad($this->latitude);
        $toLatitude = deg2rad($other->latitude);
        $haversine = $this->haversine($toLatitude - $fromLatitude)
            + cos($fromLatitude) * cos($toLatitude) * $this->haversine(deg2rad($other->longitude - $this->longitude));

        return self::EARTH_DIAMETER_METERS * asin(sqrt(min(self::MAX_HAVERSINE, $haversine)));
    }

    /**
     * The haversine of the angle, in radians.
     */
    private function haversine(float $angle): float
    {
        $sine = sin($angle * self::HALF);

        return $sine * $sine;
    }
}

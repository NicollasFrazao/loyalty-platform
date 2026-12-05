<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use DateInterval;

/**
 * A company's rules against abuse of check-ins: how long a customer waits between two, whether a
 * staff member confirms them, and where they are accepted from.
 */
final readonly class CheckInRules
{
    /**
     * The shortest cooldown, in minutes: a company cannot turn the cooldown off.
     */
    public const int MIN_COOLDOWN_MINUTES = 1;

    /**
     * The longest cooldown, in minutes (a week).
     */
    public const int MAX_COOLDOWN_MINUTES = 10_080;

    /**
     * The cooldown of a company that has not set one, in minutes (twelve hours: one visit a day
     * counts, whatever time the customer comes).
     */
    public const int DEFAULT_COOLDOWN_MINUTES = 720;

    /**
     * Sets the rules.
     *
     * @param  int  $cooldownMinutes  From MIN_COOLDOWN_MINUTES to MAX_COOLDOWN_MINUTES.
     *
     * @throws InvalidCheckInRules when the cooldown is outside its range.
     */
    public function __construct(
        public int $cooldownMinutes = self::DEFAULT_COOLDOWN_MINUTES,
        public Confirmation $confirmation = Confirmation::Automatic,
        public LocationPolicy $location = new AnyLocation,
    ) {
        if (
            $cooldownMinutes < self::MIN_COOLDOWN_MINUTES
            || $cooldownMinutes > self::MAX_COOLDOWN_MINUTES
        ) {
            throw InvalidCheckInRules::outOfRange('cooldown in minutes', $cooldownMinutes, self::MIN_COOLDOWN_MINUTES, self::MAX_COOLDOWN_MINUTES);
        }
    }

    /**
     * Decides on a visit: refused, waiting for a staff member, or confirmed at once.
     *
     * @param  CheckIn|null  $latest  The customer's latest check-in at the company that was not
     *                                rejected; null when there is none.
     *
     * @throws CheckInTooSoon when the latest check-in is within the cooldown.
     * @throws OutsideGeofence when the visit was not sent from where the company accepts.
     */
    public function admit(Visit $visit, ?CheckIn $latest): CheckInStatus
    {
        if ($latest instanceof CheckIn) {
            $allowedFrom = $latest->visit->at->add(new DateInterval("PT{$this->cooldownMinutes}M"));

            if ($visit->at < $allowedFrom) {
                throw CheckInTooSoon::until($allowedFrom);
            }
        }

        $this->location->ensureAllows($visit->location);

        return $this->confirmation === Confirmation::ByStaff ? CheckInStatus::Pending : CheckInStatus::Confirmed;
    }
}

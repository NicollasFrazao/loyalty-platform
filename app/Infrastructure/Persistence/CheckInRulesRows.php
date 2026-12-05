<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\CheckIn\AnyLocation;
use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\Confirmation;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\Geofence;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\LocationPolicy;
use App\Infrastructure\Persistence\Eloquent\CheckInRulesRecord;
use UnexpectedValueException;
use ValueError;

/**
 * Maps a row of `check_in_rules` to a company's check-in rules and back, for
 * {@see EloquentLoyaltyRules}. A geofence is three columns, all null when the company has none.
 */
final class CheckInRulesRows
{
    /**
     * The rules a row stands for.
     *
     * @throws UnexpectedValueException when the row holds a value no form writes.
     */
    public static function toRules(CheckInRulesRecord $record): CheckInRules
    {
        try {
            return new CheckInRules(
                $record->cooldown_minutes,
                Confirmation::from($record->confirmation),
                self::locationPolicy($record),
            );
        } catch (InvalidCheckInRules|ValueError $invalid) {
            throw new UnexpectedValueException("The check-in rules of company {$record->company_id} hold a value no form writes.", 0, $invalid);
        }
    }

    /**
     * The columns of the rules.
     *
     * @return array{cooldown_minutes: int, confirmation: string, geofence_latitude: float|null, geofence_longitude: float|null, geofence_radius_meters: int|null}
     */
    public static function columns(CheckInRules $rules): array
    {
        $geofence = $rules->location instanceof Geofence ? $rules->location : null;

        return [
            'cooldown_minutes' => $rules->cooldownMinutes,
            'confirmation' => $rules->confirmation->value,
            'geofence_latitude' => $geofence?->center->latitude,
            'geofence_longitude' => $geofence?->center->longitude,
            'geofence_radius_meters' => $geofence?->radiusMeters,
        ];
    }

    /**
     * The location policy of a row: a geofence when its columns are all set, anywhere otherwise.
     *
     * @throws InvalidCheckInRules when a value of the geofence is outside its range.
     */
    private static function locationPolicy(CheckInRulesRecord $record): LocationPolicy
    {
        $center = CheckInRows::coordinates($record->geofence_latitude, $record->geofence_longitude);

        if (
            ! $center instanceof Coordinates
            || $record->geofence_radius_meters === null
        ) {
            return new AnyLocation;
        }

        return new Geofence($center, $record->geofence_radius_meters);
    }
}

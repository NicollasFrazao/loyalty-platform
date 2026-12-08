<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Visit;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CheckInRecord;
use DateTimeImmutable;
use UnexpectedValueException;
use ValueError;

/**
 * The mapper from a row of `check_ins` to the domain's check-in, for {@see EloquentCheckIns}.
 */
final class CheckInRows
{
    /**
     * Maps a row to the check-in it stands for.
     *
     * @throws UnexpectedValueException when the row holds a value no code writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public static function toCheckIn(CheckInRecord $record): CheckIn
    {
        try {
            return new CheckIn(
                new CheckInId($record->id),
                new Visit(
                    new CustomerId($record->customer_id),
                    new CompanyId($record->company_id),
                    DateTimeImmutable::createFromInterface($record->checked_in_at),
                    self::coordinates($record->latitude, $record->longitude),
                ),
                CheckInStatus::from($record->status),
            );
        } catch (InvalidCheckInRules|ValueError $invalid) {
            throw new UnexpectedValueException("The check-in {$record->id} holds a value no code writes.", 0, $invalid);
        }
    }

    /**
     * Builds the point of two decimal columns; null when either is null.
     *
     * @param  string|null  $latitude  The column's decimal, as MySQL returns it.
     * @param  string|null  $longitude  The column's decimal, as MySQL returns it.
     *
     * @throws InvalidCheckInRules when a degree is outside its range.
     */
    public static function coordinates(?string $latitude, ?string $longitude): ?Coordinates
    {
        if (
            $latitude === null
            || $longitude === null
        ) {
            return null;
        }

        return new Coordinates((float) $latitude, (float) $longitude);
    }
}

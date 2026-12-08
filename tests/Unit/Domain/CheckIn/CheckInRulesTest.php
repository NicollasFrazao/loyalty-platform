<?php

declare(strict_types=1);

use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInAlreadyReviewed;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\CheckInTooSoon;
use App\Domain\CheckIn\Confirmation;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\Geofence;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\OutsideGeofence;
use App\Domain\CheckIn\Visit;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;

/**
 * Builds customer 1's visit to company 1 at the moment, from the location given.
 *
 * @throws InvalidIdentifier when a fixed id is refused, which none is.
 */
function visitAt(string $moment, ?Coordinates $location = null): Visit
{
    return new Visit(new CustomerId(1), new CompanyId(1), new DateTimeImmutable($moment), $location);
}

/**
 * Builds a confirmed check-in of the visit.
 *
 * @throws InvalidIdentifier when the fixed id is refused, which it never is.
 */
function checkedIn(Visit $visit, CheckInStatus $status = CheckInStatus::Confirmed): CheckIn
{
    return new CheckIn(new CheckInId(1), $visit, $status);
}

/**
 * Catches the cooldown error the call throws; null when it throws none.
 *
 * @param  Closure(): mixed  $call  The call that may be refused.
 */
function tooSoon(Closure $call): ?CheckInTooSoon
{
    try {
        $call();
    } catch (CheckInTooSoon $tooSoon) {
        return $tooSoon;
    }

    return null;
}

it('confirms a first check-in at once under the default rules', function (): void {
    $rules = new CheckInRules;

    expect($rules->admit(visitAt('2026-12-05 12:00'), null))->toBe(CheckInStatus::Confirmed)
        ->and($rules->cooldownMinutes)->toBe(CheckInRules::DEFAULT_COOLDOWN_MINUTES);
});

it('rejects a repeated check-in within the cooldown, and accepts it once the cooldown is over', function (): void {
    $rules = new CheckInRules(cooldownMinutes: 60);
    $latest = checkedIn(visitAt('2026-12-05 12:00'));

    expect(static fn (): CheckInStatus => $rules->admit(visitAt('2026-12-05 12:59:59'), $latest))
        ->toThrow(CheckInTooSoon::class, 'the next check-in is accepted from 2026-12-05T13:00:00')
        ->and($rules->admit(visitAt('2026-12-05 13:00'), $latest))->toBe(CheckInStatus::Confirmed);
});

it('tells when the next check-in is accepted', function (): void {
    $rules = new CheckInRules(cooldownMinutes: 90);

    expect(tooSoon(static fn (): CheckInStatus => $rules->admit(visitAt('2026-12-05 12:30'), checkedIn(visitAt('2026-12-05 12:00'))))?->allowedFrom)
        ->toEqual(new DateTimeImmutable('2026-12-05 13:30'));
});

it('leaves a check-in pending when the company confirms them at the counter', function (): void {
    $rules = new CheckInRules(confirmation: Confirmation::ByStaff);

    expect($rules->admit(visitAt('2026-12-05 12:00'), null))->toBe(CheckInStatus::Pending);
});

it('accepts a check-in inside the geofence only', function (): void {
    $counter = new Coordinates(-23.5614, -46.6559);
    $rules = new CheckInRules(location: new Geofence($counter, 100));

    expect($rules->admit(visitAt('2026-12-05 12:00', new Coordinates(-23.5620, -46.6559)), null))->toBe(CheckInStatus::Confirmed)
        ->and(static fn (): CheckInStatus => $rules->admit(visitAt('2026-12-05 12:00', new Coordinates(-23.5700, -46.6559)), null))
        ->toThrow(OutsideGeofence::class, 'The check-in was sent 956 meters from the company, which accepts up to 100 meters.')
        ->and(static fn (): CheckInStatus => $rules->admit(visitAt('2026-12-05 12:00'), null))
        ->toThrow(OutsideGeofence::class, 'only with the location of the phone');
});

it('measures the distance between two points in meters', function (): void {
    $paulista = new Coordinates(-23.5614, -46.6559);

    expect($paulista->distanceTo($paulista))->toBe(0.0)
        ->and(round(new Coordinates(0.0, 0.0)->distanceTo(new Coordinates(0.0, 1.0))))->toBe(111195.0);
});

it('refuses rules and points out of range', function (callable $build, string $message): void {
    expect($build)->toThrow(InvalidCheckInRules::class, $message);
})->with([
    'no cooldown' => [static fn (): CheckInRules => new CheckInRules(cooldownMinutes: 0), 'The cooldown in minutes must be between 1 and 10080, 0 given.'],
    'over a week' => [static fn (): CheckInRules => new CheckInRules(cooldownMinutes: 10_081), 'between 1 and 10080'],
    'tiny fence' => [static fn (): Geofence => new Geofence(new Coordinates(0.0, 0.0), 19), 'The geofence radius in meters must be between 20 and 5000, 19 given.'],
    'huge fence' => [static fn (): Geofence => new Geofence(new Coordinates(0.0, 0.0), 5_001), 'between 20 and 5000'],
    'latitude' => [static fn (): Coordinates => new Coordinates(90.5, 0.0), 'The latitude must be between -90 and 90, 90.5 given.'],
    'longitude' => [static fn (): Coordinates => new Coordinates(0.0, -180.5), 'The longitude must be between -180 and 180, -180.5 given.'],
]);

it('lets a staff member answer a pending check-in once', function (): void {
    $pending = checkedIn(visitAt('2026-12-05 12:00'), CheckInStatus::Pending);

    expect($pending->confirm()->status)->toBe(CheckInStatus::Confirmed)
        ->and($pending->reject()->status)->toBe(CheckInStatus::Rejected)
        ->and(static fn (): CheckIn => $pending->confirm()->reject())
        ->toThrow(CheckInAlreadyReviewed::class, 'Check-in 1 is already confirmed.');
});

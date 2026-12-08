<?php

declare(strict_types=1);

use App\Application\CheckIn\LevelStatus;
use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInAlreadyReviewed;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInNotFound;
use App\Domain\CheckIn\CheckInRecorded;
use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\CheckInTooSoon;
use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\CheckIn\Confirmation;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\Geofence;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\LevelReached;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\OutsideGeofence;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Money;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyStatus;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleDisabled;
use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\Subscription;
use Tests\Support\CheckIn\CheckInKit;

/**
 * Builds a ladder of Bronze from 1 check-in (1%), Silver from 3 (2.5%) and Gold from 5 (5%).
 *
 * @throws InvalidCheckInRules when the levels are refused, which these never are.
 * @throws InvalidName when a name is refused, which none is.
 */
function ladder(): Levels
{
    return new Levels(
        LevelBasis::CheckIns,
        new Level(Name::from('Bronze'), 1, CashbackRate::fromBasisPoints(100)),
        new Level(Name::from('Silver'), 3, CashbackRate::fromBasisPoints(250)),
        new Level(Name::from('Gold'), 5, CashbackRate::fromBasisPoints(500)),
    );
}

/**
 * Lists the names of the levels reached, in the order the events were published.
 *
 * @return list<string>
 */
function levelsReached(CheckInKit $kit): array
{
    return array_map(static fn (LevelReached $event): string => $event->level->name->value, $kit->events->of(LevelReached::class));
}

it('records a check-in, counts it and publishes it', function (): void {
    $kit = new CheckInKit;

    $checkIn = $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));

    expect($checkIn->status)->toBe(CheckInStatus::Confirmed)
        ->and($kit->standings->of(new CustomerId(1), new CompanyId(1))->checkIns)->toBe(1)
        ->and($kit->events->published)->toEqual([new CheckInRecorded($checkIn, $kit->customers->clock->now())])
        ->and($kit->events->first(CheckInRecorded::class)->checkIn->id)->toEqual($checkIn->id)
        ->and($kit->events->first(CheckInRecorded::class)->at)->toEqual(new DateTimeImmutable('2026-11-25 12:00:00'));
});

it('rejects a repeated check-in within the cooldown, at the same company only', function (): void {
    $kit = new CheckInKit;
    $record = $kit->recordCheckIn();
    $record->handle(new CustomerId(1), new CompanyId(1));
    $kit->customers->clock->advance('PT11H59M');

    expect(static fn (): CheckIn => $record->handle(new CustomerId(1), new CompanyId(1)))->toThrow(CheckInTooSoon::class)
        ->and($record->handle(new CustomerId(1), new CompanyId(2))->status)->toBe(CheckInStatus::Confirmed);

    $kit->customers->clock->advance('PT1M');

    expect($record->handle(new CustomerId(1), new CompanyId(1))->status)->toBe(CheckInStatus::Confirmed)
        ->and($kit->standings->of(new CustomerId(1), new CompanyId(1))->checkIns)->toBe(2);
});

it('climbs the levels at their thresholds as check-ins count, and publishes each level reached', function (): void {
    $kit = new CheckInKit;
    $owner = $kit->customers->tenancy->actAs(1, Role::Owner, 'owner@corner.example');
    $kit->configure()->setLevels($owner, ladder());
    $kit->configure()->setCheckInRules($owner, new CheckInRules(cooldownMinutes: 60));
    $levels = [];

    for ($visit = 1; $visit <= 6; $visit++) {
        $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));
        $levels[$visit] = $kit->showLevel()->handle(new CustomerId(1), new CompanyId(1))->level?->name->value;
        $kit->customers->clock->advance('PT1H');
    }

    expect($levels)->toBe([1 => 'Bronze', 2 => 'Bronze', 3 => 'Silver', 4 => 'Silver', 5 => 'Gold', 6 => 'Gold'])
        ->and(levelsReached($kit))->toBe(['Bronze', 'Silver', 'Gold'])
        ->and($kit->showLevel()->handle(new CustomerId(1), new CompanyId(1))->cashback->basisPoints)->toBe(500)
        ->and($kit->showLevel()->handle(new CustomerId(1), new CompanyId(2)))->toEqual(new LevelStatus(
            $kit->standings->of(new CustomerId(1), new CompanyId(2)),
            LevelBasis::CheckIns,
            null,
            CashbackRate::none(),
        ));
});

it('publishes the check-in before the level it reached', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveLevels(new CompanyId(1), ladder());

    $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));
    $reached = $kit->events->first(LevelReached::class);

    expect(array_map(get_class(...), $kit->events->published))->toBe([CheckInRecorded::class, LevelReached::class])
        ->and([$reached->customer->value, $reached->company->value, $reached->level->name->value])->toBe([1, 1, 'Bronze'])
        ->and($reached->at)->toEqual($kit->customers->clock->now());
});

it('follows new thresholds as soon as the company changes them', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveLevels(new CompanyId(1), ladder());
    $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));

    $kit->rules->saveLevels(new CompanyId(1), new Levels(
        LevelBasis::CheckIns,
        new Level(Name::from('Member'), 0, CashbackRate::fromBasisPoints(50)),
        new Level(Name::from('Regular'), 2, CashbackRate::fromBasisPoints(150)),
    ));

    expect($kit->showLevel()->handle(new CustomerId(1), new CompanyId(1))->level?->name->value)->toBe('Member');

    $kit->customers->clock->advance('PT12H');
    $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));

    expect(levelsReached($kit))->toBe(['Bronze', 'Regular']);
});

it('climbs levels counted on spend as purchases are counted', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveLevels(new CompanyId(1), new Levels(
        LevelBasis::Spend,
        new Level(Name::from('Regular'), 10_000, CashbackRate::fromBasisPoints(100)),
        new Level(Name::from('VIP'), 50_000, CashbackRate::fromBasisPoints(300)),
    ));
    $progression = $kit->progression();
    $now = $kit->customers->clock->now();

    $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));
    $progression->countSpend(new CustomerId(1), new CompanyId(1), Money::fromCents(9_999), $now);
    $progression->countSpend(new CustomerId(1), new CompanyId(1), Money::fromCents(1), $now);
    $progression->countSpend(new CustomerId(1), new CompanyId(1), Money::fromCents(45_000), $now);

    expect(levelsReached($kit))->toBe(['Regular', 'VIP'])
        ->and($kit->showLevel()->handle(new CustomerId(1), new CompanyId(1))->standing->spent->cents)->toBe(55_000)
        ->and($kit->showLevel()->handle(new CustomerId(1), new CompanyId(1))->cashback->basisPoints)->toBe(300);
});

it('lets only owners and managers set the rules and the levels', function (): void {
    $kit = new CheckInKit;
    $operator = $kit->customers->tenancy->actAs(1, Role::Operator, 'operator@corner.example');
    $manager = $kit->customers->tenancy->actAs(1, Role::Manager, 'manager@corner.example');

    expect(static fn () => $kit->configure()->setLevels($operator, ladder()))->toThrow(NotAllowed::class)
        ->and(static fn () => $kit->configure()->setCheckInRules($operator, new CheckInRules(cooldownMinutes: 5)))->toThrow(NotAllowed::class);

    $kit->configure()->setCheckInRules($manager, new CheckInRules(cooldownMinutes: 5));

    expect($kit->rules->checkInRulesOf(new CompanyId(1))->cooldownMinutes)->toBe(5)
        ->and($kit->rules->checkInRulesOf(new CompanyId(2))->cooldownMinutes)->toBe(CheckInRules::DEFAULT_COOLDOWN_MINUTES);
});

it('waits for a staff member when the company confirms its check-ins, and counts only the confirmed ones', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveCheckInRules(new CompanyId(1), new CheckInRules(cooldownMinutes: 60, confirmation: Confirmation::ByStaff));
    $kit->rules->saveLevels(new CompanyId(1), ladder());
    $operator = $kit->customers->tenancy->actAs(1, Role::Operator, 'operator@corner.example');
    $review = $kit->reviewCheckIns();

    $first = $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));

    expect($first->status)->toBe(CheckInStatus::Pending)
        ->and($review->pending($operator))->toEqual([$first])
        ->and($kit->events->published)->toBe([])
        ->and(static fn (): CheckIn => $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1)))->toThrow(CheckInTooSoon::class);

    $kit->customers->clock->advance('PT5M');
    $confirmed = $review->confirm($operator, $first->id);

    expect($confirmed->status)->toBe(CheckInStatus::Confirmed)
        ->and($review->pending($operator))->toBe([])
        ->and($kit->standings->of(new CustomerId(1), new CompanyId(1))->checkIns)->toBe(1)
        ->and($kit->events->of(CheckInRecorded::class))->toEqual([new CheckInRecorded($confirmed, $kit->customers->clock->now())])
        ->and(levelsReached($kit))->toBe(['Bronze'])
        ->and(static fn (): CheckIn => $review->reject($operator, $first->id))->toThrow(CheckInAlreadyReviewed::class);
});

it('never counts a rejected check-in, and lets the customer try again at once', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveCheckInRules(new CompanyId(1), new CheckInRules(confirmation: Confirmation::ByStaff));
    $operator = $kit->customers->tenancy->actAs(1, Role::Operator, 'operator@corner.example');
    $pending = $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));

    $rejected = $kit->reviewCheckIns()->reject($operator, $pending->id);

    expect($rejected->status)->toBe(CheckInStatus::Rejected)
        ->and($kit->standings->of(new CustomerId(1), new CompanyId(1))->checkIns)->toBe(0)
        ->and($kit->events->published)->toBe([])
        ->and($kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1))->status)->toBe(CheckInStatus::Pending);
});

it('never lets a staff member answer another company\'s check-in', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveCheckInRules(new CompanyId(1), new CheckInRules(confirmation: Confirmation::ByStaff));
    $pending = $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));
    $other = $kit->customers->tenancy->actAs(2, Role::Owner, 'owner@harbour.example');

    expect($kit->reviewCheckIns()->pending($other))->toBe([])
        ->and(static fn (): CheckIn => $kit->reviewCheckIns()->confirm($other, $pending->id))->toThrow(CheckInNotFound::class)
        ->and(static fn (): CheckIn => $kit->reviewCheckIns()->reject($other, new CheckInId(99)))->toThrow(CheckInNotFound::class);
});

it('refuses a check-in from outside the company\'s geofence', function (): void {
    $kit = new CheckInKit;
    $kit->rules->saveCheckInRules(new CompanyId(1), new CheckInRules(location: new Geofence(new Coordinates(-23.5614, -46.6559), 50)));
    $record = $kit->recordCheckIn();

    expect(static fn (): CheckIn => $record->handle(new CustomerId(1), new CompanyId(1), new Coordinates(-23.6, -46.6559)))->toThrow(OutsideGeofence::class)
        ->and(static fn (): CheckIn => $record->handle(new CustomerId(1), new CompanyId(1)))->toThrow(OutsideGeofence::class)
        ->and($record->handle(new CustomerId(1), new CompanyId(1), new Coordinates(-23.5616, -46.6559))->status)->toBe(CheckInStatus::Confirmed);
});

it('refuses a check-in at a company the customer does not follow, or that does not take check-ins', function (): void {
    $kit = new CheckInKit;
    $record = $kit->recordCheckIn();
    $companies = $kit->customers->tenancy->companies;

    expect(static fn (): CheckIn => $record->handle(new CustomerId(2), new CompanyId(1)))
        ->toThrow(CompanyNotFollowed::class, 'Customer 2 does not follow company 1.');

    $companies->save($companies->get(new CompanyId(1))->disable(Module::CheckIn));

    expect(static fn (): CheckIn => $record->handle(new CustomerId(1), new CompanyId(1)))->toThrow(ModuleDisabled::class)
        ->and(static fn (): array => $kit->reviewCheckIns()->pending($kit->customers->tenancy->actAs(1, Role::Owner, 'owner@corner.example')))
        ->toThrow(ModuleDisabled::class)
        ->and($kit->checkIns->latest(new CustomerId(1), new CompanyId(1)))->toBeNull();
});

it('shows a level only where the customer may check in', function (): void {
    $kit = new CheckInKit;
    $show = $kit->showLevel();
    $companies = $kit->customers->tenancy->companies;

    expect(static fn (): LevelStatus => $show->handle(new CustomerId(2), new CompanyId(1)))->toThrow(CompanyNotFollowed::class);

    $companies->save($companies->get(new CompanyId(1))->disable(Module::CheckIn));

    expect(static fn (): LevelStatus => $show->handle(new CustomerId(1), new CompanyId(1)))->toThrow(ModuleDisabled::class);
});

it('refuses a check-in at a suspended company', function (): void {
    $kit = new CheckInKit;
    $companies = $kit->customers->tenancy->companies;
    $company = $companies->get(new CompanyId(1));
    $companies->save(new Company(
        $company->id,
        $company->name,
        new Subscription($company->plan, CompanyStatus::Suspended),
        ...$company->modules(),
    ));

    $kit->recordCheckIn()->handle(new CustomerId(1), new CompanyId(1));
})->throws(CompanySuspended::class);

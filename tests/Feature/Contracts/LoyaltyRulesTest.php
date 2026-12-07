<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\Confirmation;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\Geofence;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\EloquentLoyaltyRules;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CheckIn\InMemoryLoyaltyRules;

uses(RefreshDatabase::class);

/*
 * The contract every LoyaltyRules keeps, given companies 1 and 2. The in-memory adapter is the
 * reference; the Eloquent adapter runs it on MySQL.
 */
dataset('loyalty rules', [
    'in memory' => fn (): LoyaltyRules => new InMemoryLoyaltyRules,
    'eloquent' => function (): LoyaltyRules {
        foreach ([1, 2] as $company) {
            CompanyRecord::factory()->create(['id' => $company]);
        }

        return new EloquentLoyaltyRules(app(ConnectionInterface::class));
    },
]);

it('gives the defaults to a company that set nothing', function (LoyaltyRules $rules): void {
    expect($rules->checkInRulesOf(new CompanyId(1)))->toEqual(new CheckInRules)
        ->and($rules->levelsOf(new CompanyId(1)))->toEqual(Levels::none());
})->with('loyalty rules');

it('keeps each company\'s check-in rules, geofence included, and replaces them', function (LoyaltyRules $rules): void {
    $fenced = new CheckInRules(90, Confirmation::ByStaff, new Geofence(new Coordinates(-23.5616, -46.6559), 150));
    $rules->saveCheckInRules(new CompanyId(1), $fenced);

    expect($rules->checkInRulesOf(new CompanyId(1)))->toEqual($fenced)
        ->and($rules->checkInRulesOf(new CompanyId(2)))->toEqual(new CheckInRules);

    $rules->saveCheckInRules(new CompanyId(1), new CheckInRules(cooldownMinutes: 30));

    expect($rules->checkInRulesOf(new CompanyId(1)))->toEqual(new CheckInRules(cooldownMinutes: 30));
})->with('loyalty rules');

it('keeps each company\'s levels and their basis, and replaces them all at once', function (LoyaltyRules $rules): void {
    $levels = new Levels(
        LevelBasis::Spend,
        new Level(Name::from('Gold'), 100_000, CashbackRate::fromBasisPoints(500)),
        new Level(Name::from('Member'), 0, CashbackRate::fromBasisPoints(50)),
        new Level(Name::from('Silver'), 25_000, CashbackRate::fromBasisPoints(250)),
    );
    $rules->saveLevels(new CompanyId(1), $levels);

    expect($rules->levelsOf(new CompanyId(1)))->toEqual($levels)
        ->and($rules->levelsOf(new CompanyId(2)))->toEqual(Levels::none());

    $fewer = new Levels(LevelBasis::CheckIns, new Level(Name::from('Regular'), 10, CashbackRate::fromBasisPoints(100)));
    $rules->saveLevels(new CompanyId(1), $fewer);

    expect($rules->levelsOf(new CompanyId(1)))->toEqual($fewer);

    $rules->saveLevels(new CompanyId(1), new Levels(LevelBasis::Spend));

    expect($rules->levelsOf(new CompanyId(1)))->toEqual(new Levels(LevelBasis::Spend));
})->with('loyalty rules');

it('refuses stored rules and levels that no form writes', function (): void {
    $company = CompanyRecord::factory()->create();
    $rules = new EloquentLoyaltyRules(app(ConnectionInterface::class));
    $rules->saveCheckInRules(new CompanyId($company->id), new CheckInRules);
    $rules->saveLevels(new CompanyId($company->id), new Levels(LevelBasis::Spend));
    DB::table('check_in_rules')->update(['confirmation' => 'by_robot']);
    DB::table('level_bases')->update(['basis' => 'likes']);

    expect(static fn (): CheckInRules => $rules->checkInRulesOf(new CompanyId($company->id)))
        ->toThrow(UnexpectedValueException::class, "The check-in rules of company {$company->id} hold a value no form writes.")
        ->and(static fn (): Levels => $rules->levelsOf(new CompanyId($company->id)))
        ->toThrow(UnexpectedValueException::class, "The levels of company {$company->id} hold a value no form writes.");
});

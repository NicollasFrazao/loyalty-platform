<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\LevelCalculator;
use App\Domain\CheckIn\LevelReached;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\Standing;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Money;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\CompanyId;

/**
 * Builds a level with the threshold and the cashback in basis points.
 *
 * @throws InvalidCheckInRules when the threshold or the basis points are out of range.
 * @throws InvalidName when the name is refused.
 */
function level(string $name, int $threshold, int $basisPoints): Level
{
    return new Level(Name::from($name), $threshold, CashbackRate::fromBasisPoints($basisPoints));
}

/**
 * Builds Bronze from the first check-in (1%), Silver from 5 (2.5%) and Gold from 10 (5%), given out
 * of order.
 *
 * @throws InvalidCheckInRules when the levels are refused, which these never are.
 * @throws InvalidName when a name is refused, which none is.
 */
function checkInLevels(): Levels
{
    return new Levels(LevelBasis::CheckIns, level('Gold', 10, 500), level('Bronze', 1, 100), level('Silver', 5, 250));
}

/**
 * Builds customer 1's standing at company 1 after the check-ins and the spend.
 *
 * @throws InvalidIdentifier when a fixed id is refused, which none is.
 * @throws InvalidMoney when the spend is negative.
 */
function standing(int $checkIns, int $spentCents = 0): Standing
{
    return new Standing(new CustomerId(1), new CompanyId(1), $checkIns, Money::fromCents($spentCents));
}

it('reaches each level at its threshold of check-ins, with the cashback it sets', function (int $checkIns, ?string $name, int $basisPoints): void {
    $calculator = new LevelCalculator;

    expect($calculator->levelOf(checkInLevels(), standing($checkIns))?->name->value)->toBe($name)
        ->and($calculator->cashbackOf(checkInLevels(), standing($checkIns))->basisPoints)->toBe($basisPoints);
})->with([
    'no check-in' => [0, null, 0],
    'first' => [1, 'Bronze', 100],
    'just below silver' => [4, 'Bronze', 100],
    'silver' => [5, 'Silver', 250],
    'just below gold' => [9, 'Silver', 250],
    'gold' => [10, 'Gold', 500],
    'far above gold' => [250, 'Gold', 500],
]);

it('reaches levels counted on spend by the cents spent, whatever the check-ins', function (): void {
    $levels = new Levels(LevelBasis::Spend, level('Regular', 0, 50), level('VIP', 100_000, 300));
    $calculator = new LevelCalculator;

    expect($calculator->levelOf($levels, standing(40, 99_999))?->name->value)->toBe('Regular')
        ->and($calculator->levelOf($levels, standing(0, 100_000))?->name->value)->toBe('VIP')
        ->and($calculator->levelOf($levels, standing(0)->afterSpending(Money::fromCents(60_000))->afterSpending(Money::fromCents(40_000)))?->name->value)->toBe('VIP');
});

it('gives no level and no cashback to a company without levels', function (): void {
    $calculator = new LevelCalculator;

    expect($calculator->levelOf(Levels::none(), standing(99)))->toBeNull()
        ->and($calculator->cashbackOf(Levels::none(), standing(99)))->toEqual(CashbackRate::none());
});

it('reports a level reached only when the standing climbs to a higher one', function (): void {
    $calculator = new LevelCalculator;
    $at = new DateTimeImmutable('2026-12-05 12:00');

    $first = $calculator->climb(checkInLevels(), standing(0), standing(1), $at);
    $silver = $calculator->climb(checkInLevels(), standing(4), standing(5), $at);

    expect($first)->toEqual(new LevelReached(new CustomerId(1), new CompanyId(1), level('Bronze', 1, 100), $at))
        ->and($silver?->level->name->value)->toBe('Silver')
        ->and($calculator->climb(checkInLevels(), standing(5), standing(6), $at))->toBeNull()
        ->and($calculator->climb(checkInLevels(), standing(10), standing(4), $at))->toBeNull()
        ->and($calculator->climb(Levels::none(), standing(0), standing(1), $at))->toBeNull();
});

it('keeps the levels ordered by threshold', function (): void {
    expect(array_map(static fn (Level $level): string => $level->name->value, checkInLevels()->all()))
        ->toBe(['Bronze', 'Silver', 'Gold']);
});

it('refuses levels that cannot be told apart, or out of range', function (callable $build, string $message): void {
    expect($build)->toThrow(InvalidCheckInRules::class, $message);
})->with([
    'same threshold' => [static fn (): Levels => new Levels(LevelBasis::CheckIns, level('Bronze', 5, 100), level('Silver', 5, 200)), 'Two levels cannot share the threshold 5.'],
    'same name' => [static fn (): Levels => new Levels(LevelBasis::CheckIns, level('Gold', 5, 100), level('gold', 10, 200)), 'Two levels cannot share the name "gold".'],
    'too many' => [static fn (): Levels => new Levels(LevelBasis::CheckIns, ...array_map(static fn (int $step): Level => level("Level {$step}", $step, 100), range(1, 11))), 'The number of levels must be between 0 and 10, 11 given.'],
    'negative threshold' => [static fn (): Level => level('Bronze', -1, 100), 'The level threshold must be between 0 and'],
    'negative cashback' => [static fn (): CashbackRate => CashbackRate::fromBasisPoints(-1), 'The cashback in basis points must be between 0 and 10000, -1 given.'],
    'over everything' => [static fn (): CashbackRate => CashbackRate::fromBasisPoints(10_001), 'between 0 and 10000'],
]);

it('refuses a negative amount of money', function (): void {
    Money::fromCents(-1);
})->throws(InvalidMoney::class, 'An amount of money cannot be negative, -1 cents given.');

<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\Shared\Money;

it('credits the share of the amount, rounded down to the cent', function (int $basisPoints, int $cents, int $cashback): void {
    expect(CashbackRate::fromBasisPoints($basisPoints)->applyTo(Money::fromCents($cents)))->toEqual(Money::fromCents($cashback));
})->with([
    '2.5% of 100.00' => [250, 10_000, 250],
    '2.5% of 0.99 is 2 cents, not 2.475 rounded up' => [250, 99, 2],
    '1% of 0.99 is nothing' => [100, 99, 0],
    '5% of 19.99' => [500, 1_999, 99],
    'no cashback' => [0, 10_000, 0],
    'all of the purchase' => [10_000, 1_234, 1_234],
    '0.01% of one cent' => [1, 1, 0],
]);

it('never overflows, even on the largest amount', function (): void {
    expect(CashbackRate::fromBasisPoints(9_999)->applyTo(Money::fromCents(PHP_INT_MAX))->cents)
        ->toBe(intdiv(PHP_INT_MAX, 10_000) * 9_999 + intdiv((PHP_INT_MAX % 10_000) * 9_999, 10_000));
});

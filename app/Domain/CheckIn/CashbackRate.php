<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use LogicException;

/**
 * The share of a purchase credited back to the customer, in basis points (hundredths of a percent),
 * so 2.5% is 250 and no float is involved.
 */
final readonly class CashbackRate
{
    /**
     * All of the purchase, in basis points.
     */
    public const int MAX_BASIS_POINTS = 10_000;

    /**
     * Holds a checked rate; use {@see CashbackRate::fromBasisPoints()} to build one.
     */
    private function __construct(public int $basisPoints) {}

    /**
     * Builds a rate from basis points, once they are within range.
     *
     * @param  int  $basisPoints  From 0 to MAX_BASIS_POINTS.
     *
     * @throws InvalidCheckInRules when the rate is outside its range.
     */
    public static function fromBasisPoints(int $basisPoints): self
    {
        if (
            $basisPoints < 0
            || $basisPoints > self::MAX_BASIS_POINTS
        ) {
            throw InvalidCheckInRules::outOfRange('cashback in basis points', $basisPoints, 0, self::MAX_BASIS_POINTS);
        }

        return new self($basisPoints);
    }

    /**
     * Returns the rate of no cashback, the one of a customer below every level.
     */
    public static function none(): self
    {
        return new self(0);
    }

    /**
     * Returns the cashback the rate earns on the amount, rounded down to the cent: 2.5% of 99 cents
     * is 2 cents, never 3.
     */
    public function applyTo(Money $amount): Money
    {
        // Whole multiples of MAX_BASIS_POINTS first, so the product never overflows an integer.
        $whole = intdiv($amount->cents, self::MAX_BASIS_POINTS) * $this->basisPoints;
        $rest = intdiv(($amount->cents % self::MAX_BASIS_POINTS) * $this->basisPoints, self::MAX_BASIS_POINTS);

        try {
            return Money::fromCents($whole + $rest);
        } catch (InvalidMoney $impossible) {
            // A rate of zero or more, of an amount of zero or more, is never negative.
            throw new LogicException($impossible->getMessage(), 0, $impossible);
        }
    }
}

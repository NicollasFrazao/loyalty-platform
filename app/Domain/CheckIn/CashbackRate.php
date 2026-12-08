<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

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
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * An amount of money, as a whole number of cents and never negative, so no rounding ever creeps in.
 */
final readonly class Money
{
    /**
     * Holds a checked amount; use {@see Money::fromCents()} to build one.
     */
    private function __construct(public int $cents) {}

    /**
     * Builds an amount from a number of cents, once it is not negative.
     *
     * @throws InvalidMoney when the amount is negative.
     */
    public static function fromCents(int $cents): self
    {
        if ($cents < 0) {
            throw InvalidMoney::negative($cents);
        }

        return new self($cents);
    }

    /**
     * Returns the amount of no money at all.
     */
    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Adds the other amount to this one and returns the sum.
     */
    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }
}

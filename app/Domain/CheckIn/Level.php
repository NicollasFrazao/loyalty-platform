<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\Name;

/**
 * A rank a customer reaches at a company once their standing meets its threshold; it sets their
 * cashback.
 */
final readonly class Level
{
    /**
     * Takes the level's name, its threshold and the cashback it sets.
     *
     * @param  int  $threshold  What the customer must reach, in the unit of the company's basis:
     *                          confirmed check-ins, or cents spent. Zero for a level every customer has.
     *
     * @throws InvalidCheckInRules when the threshold is negative.
     */
    public function __construct(
        public Name $name,
        public int $threshold,
        public CashbackRate $cashback,
    ) {
        if ($threshold < 0) {
            throw InvalidCheckInRules::outOfRange('level threshold', $threshold, 0, PHP_INT_MAX);
        }
    }
}

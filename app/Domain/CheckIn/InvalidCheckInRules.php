<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainError;

/**
 * A company's check-in rules or levels were refused: a value is out of its range, or the levels
 * contradict each other.
 */
final class InvalidCheckInRules extends DomainError
{
    /**
     * A number is outside the range it must fall in.
     */
    public static function outOfRange(string $what, int|float $value, int $min, int $max): self
    {
        return new self("The {$what} must be between {$min} and {$max}, {$value} given.");
    }

    /**
     * Two levels share a threshold, so neither is above the other.
     */
    public static function sameThreshold(int $threshold): self
    {
        return new self("Two levels cannot share the threshold {$threshold}.");
    }

    /**
     * Two levels share a name, so a customer could not tell them apart.
     */
    public static function sameName(string $name): self
    {
        return new self("Two levels cannot share the name \"{$name}\".");
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a company's check-in rules or levels are refused: a value is out of its
 * range, or the levels contradict each other.
 */
final class InvalidCheckInRules extends DomainError
{
    /**
     * Builds the error for a number outside the range it must fall in.
     */
    public static function outOfRange(string $what, int|float $value, int $min, int $max): self
    {
        return new self("The {$what} must be between {$min} and {$max}, {$value} given.");
    }

    /**
     * Builds the error for two levels that share a threshold, so neither is above the other.
     */
    public static function sameThreshold(int $threshold): self
    {
        return new self("Two levels cannot share the threshold {$threshold}.");
    }

    /**
     * Builds the error for two levels that share a name, so a customer could not tell them apart.
     */
    public static function sameName(string $name): self
    {
        return new self("Two levels cannot share the name \"{$name}\".");
    }
}

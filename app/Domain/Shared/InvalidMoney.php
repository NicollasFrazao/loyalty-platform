<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * An amount of money was built from a value no amount can have.
 */
final class InvalidMoney extends DomainError
{
    /**
     * Builds the error for a negative number of cents.
     */
    public static function negative(int $cents): self
    {
        return new self("An amount of money cannot be negative, {$cents} cents given.");
    }
}

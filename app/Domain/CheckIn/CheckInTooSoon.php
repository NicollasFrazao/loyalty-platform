<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainError;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * The error raised when a customer checks in at a company again before the company's cooldown is
 * over.
 */
final class CheckInTooSoon extends DomainError
{
    /**
     * Holds the moment the next check-in is accepted; use {@see CheckInTooSoon::until()} to build one.
     */
    private function __construct(public readonly DateTimeImmutable $allowedFrom)
    {
        parent::__construct(sprintf(
            'This customer checked in here a moment ago; the next check-in is accepted from %s.',
            $allowedFrom->format(DateTimeInterface::ATOM),
        ));
    }

    /**
     * Builds the error, with the moment the next check-in is accepted.
     */
    public static function until(DateTimeImmutable $allowedFrom): self
    {
        return new self($allowedFrom);
    }
}

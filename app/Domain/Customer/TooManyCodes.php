<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a phone asks for more codes than the policy allows in its window.
 */
final class TooManyCodes extends DomainError
{
    /**
     * Builds the error, which tells the phone to wait a few minutes.
     */
    public static function create(): self
    {
        return new self('This phone asked for too many codes; wait a few minutes.');
    }
}

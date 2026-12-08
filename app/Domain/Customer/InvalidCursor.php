<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a cursor names no position in a list: it was not given by the list, or was
 * changed on the way.
 */
final class InvalidCursor extends DomainError
{
    /**
     * Builds the error for a cursor that cannot be read.
     */
    public static function unreadable(): self
    {
        return new self('The cursor is not one this list gave.');
    }
}

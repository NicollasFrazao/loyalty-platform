<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when an account of another staff member, of any company, already signs in with
 * the email address.
 */
final class EmailTaken extends DomainError
{
    /**
     * Builds the error, which does not repeat the address.
     */
    public static function create(): self
    {
        return new self('A staff member already signs in with this email address.');
    }
}

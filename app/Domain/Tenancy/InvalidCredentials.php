<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a sign-in fails; the same error for an unknown email and a wrong password.
 */
final class InvalidCredentials extends DomainError
{
    /**
     * Builds the error, which does not say whether the email or the password was wrong.
     */
    public static function create(): self
    {
        return new self('The email or the password is wrong.');
    }
}

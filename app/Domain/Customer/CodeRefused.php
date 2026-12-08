<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a code does not open the account: wrong, expired, used or out of attempts.
 *
 * The same error for all, so a guess learns nothing.
 */
final class CodeRefused extends DomainError
{
    /**
     * Builds the error, the same for every reason a code is refused.
     */
    public static function create(): self
    {
        return new self('The code is wrong, expired or used up; ask for a new one.');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\DomainError;

/**
 * The error raised when no customer has the id, or the account was deleted.
 */
final class CustomerNotFound extends DomainError
{
    /**
     * Builds the error for the customer id that matched no account.
     */
    public static function withId(CustomerId $id): self
    {
        return new self("No customer has the id {$id->value}.");
    }
}

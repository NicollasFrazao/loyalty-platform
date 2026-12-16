<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\DomainError;

/**
 * The error raised when no customer has the id or the phone, or the account was deleted.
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

    /**
     * Builds the error for a phone no account signs in with; the message leaves the number out, so
     * it never reaches a log.
     */
    public static function withPhone(): self
    {
        return new self('No customer signs in with the phone given.');
    }
}

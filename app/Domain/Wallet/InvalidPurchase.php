<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a purchase is recorded with a value no purchase can have; the field says
 * which.
 */
final class InvalidPurchase extends DomainError
{
    /**
     * Holds the field and the message; use {@see InvalidPurchase::of()} to build one.
     */
    private function __construct(
        public readonly PurchaseField $field,
        string $message,
    ) {
        parent::__construct($message);
    }

    /**
     * Builds the error for one field, with the reason it was refused.
     */
    public static function of(PurchaseField $field, string $reason): self
    {
        return new self($field, "Invalid purchase {$field->value}: {$reason}.");
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Shared\DomainError;
use App\Domain\Tenancy\CompanyId;
use Throwable;

/**
 * The error raised when a purchase reference the company already recorded comes back with another
 * customer or another amount; a reference names one purchase, and is credited once.
 */
final class PurchaseReferenceReused extends DomainError
{
    /**
     * Builds the error for the reference and the company that recorded it.
     *
     * @param  Throwable|null  $previous  What the storage refused the entry with, if it was the
     *                                    storage that found the reference taken.
     */
    public static function at(CompanyId $company, PurchaseReference $reference, ?Throwable $previous = null): self
    {
        return new self("Company {$company->value} already recorded another purchase as \"{$reference->value}\".", 0, $previous);
    }
}

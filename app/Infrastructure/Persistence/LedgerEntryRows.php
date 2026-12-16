<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Wallet\EntryKind;
use App\Domain\Wallet\LedgerEntry;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\Purchase;
use App\Domain\Wallet\PurchaseReference;
use App\Domain\Wallet\WalletEntryId;
use App\Infrastructure\Persistence\Eloquent\WalletEntryRecord;
use App\Infrastructure\Persistence\Eloquent\WalletRecord;
use DateTimeImmutable;
use UnexpectedValueException;
use ValueError;

/**
 * The mapper from a row of `wallet_entries` to the domain's ledger entry, for
 * {@see EloquentWalletLedger}.
 */
final class LedgerEntryRows
{
    /**
     * Maps a row of the wallet to the entry it stands for.
     *
     * @throws UnexpectedValueException when the row holds a value no code writes.
     */
    public static function toEntry(WalletEntryRecord $record, WalletRecord $wallet): LedgerEntry
    {
        if (
            $record->purchase_reference === null
            || $record->purchase_cents === null
        ) {
            throw new UnexpectedValueException("The ledger entry {$record->id} records no purchase, which no code writes yet.");
        }

        try {
            $purchase = Purchase::of(
                new CompanyId($wallet->company_id),
                new CustomerId($wallet->customer_id),
                PurchaseReference::from($record->purchase_reference),
                Money::fromCents($record->purchase_cents),
            );
            $entry = new NewLedgerEntry(
                EntryKind::from($record->kind),
                Money::fromCents(abs($record->amount_cents)),
                $purchase,
                DateTimeImmutable::createFromInterface($record->recorded_at),
            );
        } catch (DomainError|ValueError $invalid) {
            throw new UnexpectedValueException("The ledger entry {$record->id} holds a value no code writes.", 0, $invalid);
        }

        return new LedgerEntry(self::id($record), $entry);
    }

    /**
     * Returns the entry's stored key.
     *
     * @throws UnexpectedValueException when the key is not positive, which the table never gives.
     */
    public static function id(WalletEntryRecord $record): WalletEntryId
    {
        try {
            return new WalletEntryId($record->id);
        } catch (DomainError $invalid) {
            throw new UnexpectedValueException("The ledger entry key {$record->id} is not positive.", 0, $invalid);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

/**
 * One movement of a wallet, as the ledger keeps it: never changed and never removed once written. A
 * correction is a new entry.
 */
final readonly class LedgerEntry
{
    /**
     * Pairs the stored key with what was appended.
     */
    public function __construct(
        public WalletEntryId $id,
        public NewLedgerEntry $entry,
    ) {}
}

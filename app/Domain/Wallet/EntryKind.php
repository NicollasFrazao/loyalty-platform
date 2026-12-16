<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

/**
 * What a ledger entry does to a wallet: a credit adds to the balance; a debit (balance spent), an
 * expiry (balance that ran out) and a reversal (a credit taken back) take from it.
 */
enum EntryKind: string
{
    case Credit = 'credit';
    case Debit = 'debit';
    case Expiry = 'expiry';
    case Reversal = 'reversal';

    /**
     * Tells whether an entry of this kind adds its amount to the balance, rather than taking it away.
     */
    public function addsToBalance(): bool
    {
        return match ($this) {
            self::Credit => true,
            self::Debit, self::Expiry, self::Reversal => false,
        };
    }
}

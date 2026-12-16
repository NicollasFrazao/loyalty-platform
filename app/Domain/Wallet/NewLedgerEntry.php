<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * A ledger entry about to be appended: its kind, its amount, the purchase it records and when.
 *
 * The wallet is the purchase's customer at the purchase's company.
 */
final readonly class NewLedgerEntry
{
    /**
     * Takes the kind, the amount, the purchase and the moment.
     *
     * @param  Money  $amount  How much the entry moves; its kind says in which direction.
     */
    public function __construct(
        public EntryKind $kind,
        public Money $amount,
        public Purchase $purchase,
        public DateTimeImmutable $at,
    ) {}

    /**
     * Builds the credit of the cashback a purchase earned; zero cents still records the purchase, so
     * it is never credited again.
     */
    public static function cashbackFor(Purchase $purchase, Money $cashback, DateTimeImmutable $at): self
    {
        return new self(EntryKind::Credit, $cashback, $purchase, $at);
    }

    /**
     * Returns what the entry does to the balance, in cents: its amount, negative when it takes from
     * the wallet.
     */
    public function signedCents(): int
    {
        return $this->kind->addsToBalance() ? $this->amount->cents : -$this->amount->cents;
    }
}

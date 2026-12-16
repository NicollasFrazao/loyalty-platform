<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;

/**
 * The append-only ledger of every wallet, one wallet per customer and company (port; implemented in
 * Infrastructure).
 *
 * A balance is never stored: it is the sum of the wallet's entries.
 */
interface WalletLedger
{
    /**
     * Holds the customer's wallet at the company until the surrounding transaction ends, so that
     * whatever moves it next runs one at a time; creates the wallet the first time.
     *
     * Take it before the standing's hold: every path that holds both takes the wallet first, so two
     * of them never wait for each other.
     */
    public function hold(CustomerId $customer, CompanyId $company): void;

    /**
     * Returns the balance of the customer's wallet at the company: the sum of its entries, zero when
     * it has none.
     */
    public function balanceOf(CustomerId $customer, CompanyId $company): Money;

    /**
     * Finds the entry the company appended for the purchase reference, whichever customer it
     * credited; null when the reference is new at the company.
     */
    public function creditFor(CompanyId $company, PurchaseReference $reference): ?LedgerEntry;

    /**
     * Writes the entry at the end of its wallet's ledger and returns it with its id.
     *
     * Call it after {@see WalletLedger::hold()} of the entry's wallet, in the same transaction.
     *
     * @throws PurchaseReferenceReused when the company already has an entry for the purchase's
     *                                 reference.
     */
    public function append(NewLedgerEntry $entry): LedgerEntry;
}

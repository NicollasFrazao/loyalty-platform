<?php

declare(strict_types=1);

namespace Tests\Support\Wallet;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Wallet\LedgerEntry;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\PurchaseReference;
use App\Domain\Wallet\PurchaseReferenceReused;
use App\Domain\Wallet\WalletEntryId;
use App\Domain\Wallet\WalletLedger;

/**
 * An in-memory ledger: a list of entries that only grows.
 */
final class InMemoryWalletLedger implements WalletLedger
{
    /**
     * The entries, in the order they were appended.
     *
     * @var list<LedgerEntry>
     */
    private array $entries = [];

    /**
     * Holds nothing: one process owns the memory, so purchases already run one at a time.
     */
    public function hold(CustomerId $customer, CompanyId $company): void {}

    /**
     * Adds up the wallet's entries.
     *
     * @throws InvalidMoney when they add up to less than zero, which no test appends.
     */
    public function balanceOf(CustomerId $customer, CompanyId $company): Money
    {
        $cents = 0;

        foreach ($this->entries as $stored) {
            $purchase = $stored->entry->purchase;

            if (
                $purchase->customer->value !== $customer->value
                || $purchase->company->value !== $company->value
            ) {
                continue;
            }

            $cents += $stored->entry->signedCents();
        }

        return Money::fromCents($cents);
    }

    /**
     * Finds the company's entry for the reference.
     */
    public function creditFor(CompanyId $company, PurchaseReference $reference): ?LedgerEntry
    {
        foreach ($this->entries as $stored) {
            $purchase = $stored->entry->purchase;

            if (
                $purchase->company->value === $company->value
                && $purchase->reference->value === $reference->value
            ) {
                return $stored;
            }
        }

        return null;
    }

    /**
     * Appends the entry, with the next id.
     *
     * @throws PurchaseReferenceReused when the company already has an entry for the reference.
     * @throws InvalidIdentifier when the next id is not positive, which it never is.
     */
    public function append(NewLedgerEntry $entry): LedgerEntry
    {
        $purchase = $entry->purchase;

        if ($this->creditFor($purchase->company, $purchase->reference) instanceof LedgerEntry) {
            throw PurchaseReferenceReused::at($purchase->company, $purchase->reference);
        }

        $stored = new LedgerEntry(new WalletEntryId(count($this->entries) + 1), $entry);
        $this->entries[] = $stored;

        return $stored;
    }

    /**
     * Counts the entries of every wallet.
     */
    public function count(): int
    {
        return count($this->entries);
    }
}

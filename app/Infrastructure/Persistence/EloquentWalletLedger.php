<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Wallet\LedgerEntry;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\PurchaseReference;
use App\Domain\Wallet\PurchaseReferenceReused;
use App\Domain\Wallet\WalletLedger;
use App\Infrastructure\Persistence\Eloquent\WalletEntryRecord;
use App\Infrastructure\Persistence\Eloquent\WalletRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use UnexpectedValueException;

/**
 * The ledger, kept in `wallets` (one row per customer and company, the lock) and `wallet_entries`
 * (append-only; this class only ever inserts into it).
 *
 * The connection reads at `READ COMMITTED` (`config/database.php`), so a read made after
 * {@see EloquentWalletLedger::hold()} sees the purchase that held the wallet before, even when the
 * transaction read something before it waited.
 */
final readonly class EloquentWalletLedger implements WalletLedger
{
    /**
     * Creates the wallet's row when it is missing and locks it (`SELECT ... FOR UPDATE`) until the
     * transaction ends.
     *
     * `INSERT IGNORE` waits on the unique key while another transaction creates the same row.
     */
    public function hold(CustomerId $customer, CompanyId $company): void
    {
        WalletRecord::query()->insertOrIgnore(['customer_id' => $customer->value, 'company_id' => $company->value]);
        $this->wallet($customer, $company)->lockForUpdate()->first();
    }

    /**
     * Adds up the wallet's entries.
     *
     * @throws UnexpectedValueException when they add up to less than zero, which no entry written
     *                                  here allows.
     */
    public function balanceOf(CustomerId $customer, CompanyId $company): Money
    {
        $sum = WalletEntryRecord::query()
            ->whereIn('wallet_id', $this->wallet($customer, $company)->select('id'))
            ->sum('amount_cents');

        try {
            return Money::fromCents((int) $sum);
        } catch (InvalidMoney $negative) {
            throw new UnexpectedValueException("The wallet of customer {$customer->value} at company {$company->value} adds up to less than zero.", 0, $negative);
        }
    }

    /**
     * Finds the company's entry for the reference, with the wallet it belongs to.
     *
     * @throws UnexpectedValueException when the row holds a value no code writes.
     */
    public function creditFor(CompanyId $company, PurchaseReference $reference): ?LedgerEntry
    {
        $record = WalletEntryRecord::query()
            ->where('company_id', $company->value)
            ->where('purchase_reference', $reference->value)
            ->first();

        if ($record === null) {
            return null;
        }

        return LedgerEntryRows::toEntry($record, WalletRecord::query()->findOrFail($record->wallet_id));
    }

    /**
     * Inserts the entry into its wallet's ledger, which {@see EloquentWalletLedger::hold()} created.
     *
     * @throws PurchaseReferenceReused when the company already has an entry for the reference: the
     *                                 unique key refuses it, even for another customer's wallet.
     * @throws UnexpectedValueException when the wallet was never held, or the table gives a key
     *                                  that is not positive, which it never does.
     */
    public function append(NewLedgerEntry $entry): LedgerEntry
    {
        $purchase = $entry->purchase;
        $wallet = $this->wallet($purchase->customer, $purchase->company)->first()
            ?? throw new UnexpectedValueException("Customer {$purchase->customer->value} has no wallet at company {$purchase->company->value}; hold it first.");
        $record = new WalletEntryRecord;

        try {
            $record->forceFill([
                'wallet_id' => $wallet->id,
                'company_id' => $purchase->company->value,
                'kind' => $entry->kind->value,
                'amount_cents' => $entry->signedCents(),
                'purchase_reference' => $purchase->reference->value,
                'purchase_cents' => $purchase->amount->cents,
                'recorded_at' => $entry->at,
            ])->save();
        } catch (UniqueConstraintViolationException $duplicate) {
            throw PurchaseReferenceReused::at($purchase->company, $purchase->reference, $duplicate);
        }

        return new LedgerEntry(LedgerEntryRows::id($record), $entry);
    }

    /**
     * The customer's wallet at the company.
     *
     * @return Builder<WalletRecord>
     */
    private function wallet(CustomerId $customer, CompanyId $company): Builder
    {
        return WalletRecord::query()
            ->where('customer_id', $customer->value)
            ->where('company_id', $company->value);
    }
}

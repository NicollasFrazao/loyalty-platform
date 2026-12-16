<?php

declare(strict_types=1);

namespace App\Application\Wallet;

use App\Application\CheckIn\LevelProgression;
use App\Application\Tenancy\ActingStaff;
use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\Customer\CustomerNotFound;
use App\Domain\Shared\Clock;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\ModuleDisabled;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\LedgerEntry;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\Purchase;
use App\Domain\Wallet\PurchaseReferenceReused;
use App\Domain\Wallet\WalletLedger;

/**
 * The use case of a staff member recording a customer's purchase at the counter: it credits the
 * cashback of the customer's level to their wallet and counts the purchase as spend. Every role may
 * record one.
 *
 * A purchase is credited once: the company's reference for it is the key, so sending the same
 * purchase again (a double click, a retry) changes nothing.
 */
final readonly class CreditCashback
{
    /**
     * Takes the gate, the ledger, the progression and the clock.
     */
    public function __construct(
        private PurchaseGate $gate,
        private WalletLedger $ledger,
        private LevelProgression $progression,
        private Clock $clock,
    ) {}

    /**
     * Credits the purchase's cashback and returns the entry; for a purchase already recorded, returns
     * the entry it was credited with, and credits and counts nothing.
     *
     * The cashback is the purchase times the rate of the level the customer had before it, rounded
     * down to the cent; the purchase then counts towards their next level.
     *
     * Run it in a transaction: it holds the customer's wallet and then their standing, so two
     * purchases of the same customer are recorded one after the other, and the second one sees the
     * first.
     *
     * @throws InvalidPurchase when the amount is zero.
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled cashback.
     * @throws CustomerNotFound when no customer signs in with the phone.
     * @throws CompanyNotFollowed when the customer does not follow the company.
     * @throws PurchaseReferenceReused when the company recorded the reference for another customer or
     *                                 another amount.
     */
    public function handle(ActingStaff $acting, PurchaseInput $input): LedgerEntry
    {
        $company = $acting->company;
        $reference = $input->reference;
        $amount = $input->amount;
        $customer = $this->gate->customerOf($company, $input->phone);
        $purchase = Purchase::of($company->id, $customer, $reference, $amount);

        $this->ledger->hold($customer, $company->id);
        $this->progression->hold($customer, $company->id);
        $recorded = $this->ledger->creditFor($company->id, $reference);

        if ($recorded instanceof LedgerEntry) {
            return $recorded->entry->purchase->isSameAs($purchase)
                ? $recorded
                : throw PurchaseReferenceReused::at($company->id, $reference);
        }

        $now = $this->clock->now();
        $cashback = $this->progression->cashbackOf($customer, $company->id)->applyTo($amount);
        $entry = $this->ledger->append(NewLedgerEntry::cashbackFor($purchase, $cashback, $now));
        $this->progression->countSpend($customer, $company->id, $amount, $now);

        return $entry;
    }
}

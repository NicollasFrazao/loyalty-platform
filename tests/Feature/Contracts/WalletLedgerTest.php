<?php

declare(strict_types=1);

use App\Domain\Customer\CustomerId;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\LedgerEntry;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\Purchase;
use App\Domain\Wallet\PurchaseReference;
use App\Domain\Wallet\PurchaseReferenceReused;
use App\Domain\Wallet\WalletLedger;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\EloquentCustomerRepository;
use App\Infrastructure\Persistence\EloquentWalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Wallet\InMemoryWalletLedger;

uses(RefreshDatabase::class);

/*
 * The contract every WalletLedger keeps, given companies 1 and 2 and two customers. The in-memory
 * adapter is the reference; the Eloquent adapter runs it on MySQL. Every append follows the hold of
 * its wallet, as the use case does.
 */
dataset('ledgers', [
    'in memory' => fn (): array => [new InMemoryWalletLedger, new CustomerId(1), new CustomerId(2)],
    'eloquent' => function (): array {
        foreach ([1, 2] as $company) {
            CompanyRecord::factory()->create(['id' => $company]);
        }

        $customers = new EloquentCustomerRepository;
        $now = new DateTimeImmutable;

        return [
            new EloquentWalletLedger,
            $customers->register(PhoneNumber::from('+5511912345678'), $now),
            $customers->register(PhoneNumber::from('+5521987654321'), $now),
        ];
    },
]);

/**
 * Holds the purchase's wallet and appends the credit of its cashback, for a purchase of ten times
 * the cashback.
 *
 * @throws InvalidIdentifier when the company id is not positive.
 * @throws InvalidPurchase when the reference is refused or the cashback is zero.
 * @throws InvalidMoney when the cashback is negative.
 * @throws PurchaseReferenceReused when the company already has an entry for the reference.
 */
function creditOf(WalletLedger $ledger, CustomerId $customer, int $company, string $reference, int $cashback): LedgerEntry
{
    $purchase = Purchase::of(new CompanyId($company), $customer, PurchaseReference::from($reference), Money::fromCents($cashback * 10));
    $ledger->hold($customer, $purchase->company);

    return $ledger->append(NewLedgerEntry::cashbackFor($purchase, Money::fromCents($cashback), new DateTimeImmutable('2026-12-16 10:00:00')));
}

it('starts every wallet empty', function (WalletLedger $ledger, CustomerId $me): void {
    $ledger->hold($me, new CompanyId(1));

    expect($ledger->balanceOf($me, new CompanyId(1)))->toEqual(Money::zero())
        ->and($ledger->balanceOf($me, new CompanyId(2)))->toEqual(Money::zero())
        ->and($ledger->creditFor(new CompanyId(1), PurchaseReference::from('NF-1')))->toBeNull();
})->with('ledgers');

it('keeps each entry as appended, and finds it by the company and the reference', function (WalletLedger $ledger, CustomerId $me): void {
    $entry = creditOf($ledger, $me, 1, 'NF-1', 25);

    expect($ledger->creditFor(new CompanyId(1), PurchaseReference::from('NF-1')))->toEqual($entry)
        ->and($entry->entry->purchase->customer)->toEqual($me)
        ->and($ledger->creditFor(new CompanyId(2), PurchaseReference::from('NF-1')))->toBeNull()
        ->and($ledger->creditFor(new CompanyId(1), PurchaseReference::from('nf-1')))->toBeNull();
})->with('ledgers');

it('sums each wallet\'s entries into its balance, and only its own', function (WalletLedger $ledger, CustomerId $me, CustomerId $other): void {
    creditOf($ledger, $me, 1, 'NF-1', 25);
    creditOf($ledger, $me, 1, 'NF-2', 40);
    creditOf($ledger, $other, 1, 'NF-3', 7);
    creditOf($ledger, $me, 2, 'NF-1', 100);

    expect($ledger->balanceOf($me, new CompanyId(1)))->toEqual(Money::fromCents(65))
        ->and($ledger->balanceOf($other, new CompanyId(1)))->toEqual(Money::fromCents(7))
        ->and($ledger->balanceOf($me, new CompanyId(2)))->toEqual(Money::fromCents(100))
        ->and($ledger->balanceOf($other, new CompanyId(2)))->toEqual(Money::zero());
})->with('ledgers');

it('gives every entry its own id', function (WalletLedger $ledger, CustomerId $me): void {
    $first = creditOf($ledger, $me, 1, 'NF-1', 25);
    $second = creditOf($ledger, $me, 1, 'NF-2', 25);

    expect($second->id->value)->not->toBe($first->id->value);
})->with('ledgers');

it('refuses a second entry under a reference the company has, whoever the customer', function (WalletLedger $ledger, CustomerId $me, CustomerId $other): void {
    creditOf($ledger, $me, 1, 'NF-1', 25);

    expect(static fn (): LedgerEntry => creditOf($ledger, $me, 1, 'NF-1', 25))->toThrow(PurchaseReferenceReused::class)
        ->and(static fn (): LedgerEntry => creditOf($ledger, $other, 1, 'NF-1', 30))->toThrow(PurchaseReferenceReused::class)
        ->and($ledger->balanceOf($me, new CompanyId(1)))->toEqual(Money::fromCents(25))
        ->and($ledger->balanceOf($other, new CompanyId(1)))->toEqual(Money::zero());
})->with('ledgers');

it('takes a reference whose case differs as another purchase', function (WalletLedger $ledger, CustomerId $me): void {
    creditOf($ledger, $me, 1, 'NF-1', 25);
    creditOf($ledger, $me, 1, 'nf-1', 30);

    expect($ledger->balanceOf($me, new CompanyId(1)))->toEqual(Money::fromCents(55));
})->with('ledgers');

<?php

declare(strict_types=1);

use App\Domain\Customer\CustomerId;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\Purchase;
use App\Domain\Wallet\PurchaseReference;
use App\Domain\Wallet\PurchaseReferenceReused;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\WalletEntryRecord;
use App\Infrastructure\Persistence\EloquentCustomerRepository;
use App\Infrastructure\Persistence\EloquentWalletLedger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What only the Eloquent ledger does: the tables it keeps, the signed amounts it sums, and the rows
 * it never changes.
 */
uses(RefreshDatabase::class);

/**
 * Creates company 1 and a customer, and credits them 25 cents for the purchase "NF-1".
 *
 * @throws InvalidCustomerData when the fixed phone is refused, which it never is.
 * @throws InvalidIdentifier when a fixed id is refused, which none is.
 * @throws InvalidPurchase when the fixed purchase is refused, which it never is.
 * @throws InvalidMoney when a fixed amount is refused, which none is.
 * @throws PurchaseReferenceReused when the reference is taken, which it never is on a fresh database.
 */
function storedCredit(): CustomerId
{
    CompanyRecord::factory()->create(['id' => 1]);
    $customer = new EloquentCustomerRepository()->register(PhoneNumber::from('+5511912345678'), new DateTimeImmutable);
    $ledger = new EloquentWalletLedger;
    $purchase = Purchase::of(new CompanyId(1), $customer, PurchaseReference::from('NF-1'), Money::fromCents(1_000));
    $ledger->hold($customer, new CompanyId(1));
    $ledger->append(NewLedgerEntry::cashbackFor($purchase, Money::fromCents(25), new DateTimeImmutable('2026-12-16 10:00:00')));

    return $customer;
}

it('stores no balance in a wallet, and one signed row per entry', function (): void {
    storedCredit();

    expect(Schema::getColumnListing('wallets'))->toEqualCanonicalizing(['id', 'company_id', 'customer_id'])
        ->and((array) DB::table('wallet_entries')->sole())->toMatchArray([
            'company_id' => 1,
            'kind' => 'credit',
            'amount_cents' => 25,
            'purchase_reference' => 'NF-1',
            'purchase_cents' => 1_000,
        ]);
});

it('sums the signed amounts of the rows, so an entry that takes from the wallet lowers the balance', function (): void {
    $customer = storedCredit();
    DB::table('wallet_entries')->insert([
        'wallet_id' => DB::table('wallet_entries')->value('wallet_id'),
        'company_id' => 1,
        'kind' => 'debit',
        'amount_cents' => -10,
        'recorded_at' => '2026-12-16 11:00:00',
    ]);

    expect(new EloquentWalletLedger()->balanceOf($customer, new CompanyId(1)))->toEqual(Money::fromCents(15));
});

it('refuses to update or delete a stored entry', function (): void {
    storedCredit();
    $entry = WalletEntryRecord::query()->sole();

    expect(static fn (): bool => $entry->forceFill(['amount_cents' => 1_000])->save())->toThrow(LogicException::class, 'never updated')
        ->and(static fn (): ?bool => $entry->delete())->toThrow(LogicException::class, 'never deleted')
        ->and(WalletEntryRecord::query()->sole()->amount_cents)->toBe(25);
});

it('keeps one wallet per customer and company, however often it is held', function (): void {
    $customer = storedCredit();
    $ledger = new EloquentWalletLedger;

    $ledger->hold($customer, new CompanyId(1));
    $ledger->hold($customer, new CompanyId(1));

    expect(DB::table('wallets')->count())->toBe(1);
});

it('keeps a ledger when its company is deleted', function (): void {
    storedCredit();

    expect(static fn (): int => DB::table('companies')->delete())->toThrow(QueryException::class);
});

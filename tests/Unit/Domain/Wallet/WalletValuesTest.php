<?php

declare(strict_types=1);

use App\Domain\Customer\CustomerId;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Wallet\EntryKind;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\NewLedgerEntry;
use App\Domain\Wallet\Purchase;
use App\Domain\Wallet\PurchaseField;
use App\Domain\Wallet\PurchaseReference;

/**
 * Returns the field of the purchase error the callback raises; null when it raises none.
 *
 * @param  Closure(): mixed  $build  What builds the value.
 */
function refusedPurchaseField(Closure $build): ?PurchaseField
{
    try {
        $build();
    } catch (InvalidPurchase $error) {
        return $error->field;
    }

    return null;
}

it('reads a purchase reference without the spaces around it, and keeps its case', function (): void {
    expect(PurchaseReference::from('  NF-2026/0042#a ')->value)->toBe('NF-2026/0042#a')
        ->and(PurchaseReference::from(str_repeat('9', 64))->value)->toHaveLength(64);
});

it('refuses a purchase reference that is empty, too long, or has a space or a character outside ASCII', function (string $text): void {
    expect(refusedPurchaseField(static fn (): PurchaseReference => PurchaseReference::from($text)))->toBe(PurchaseField::Reference);
})->with([
    'empty' => [''],
    'only spaces' => ['   '],
    'too long' => [str_repeat('9', 65)],
    'a space inside' => ['NF 42'],
    'an accent' => ['NOTA-Nº42'],
    'a control character' => ["NF\t42"],
]);

it('refuses a purchase of nothing', function (): void {
    $build = static fn (): Purchase => Purchase::of(new CompanyId(1), new CustomerId(1), PurchaseReference::from('A1'), Money::zero());

    expect(refusedPurchaseField($build))->toBe(PurchaseField::Amount)
        ->and($build)->toThrow(InvalidPurchase::class, 'Invalid purchase amount: a purchase costs at least one cent.');
});

it('tells a purchase sent again from another purchase under the same reference', function (): void {
    $purchase = static fn (int $company, int $customer, string $reference, int $cents): Purchase => Purchase::of(
        new CompanyId($company),
        new CustomerId($customer),
        PurchaseReference::from($reference),
        Money::fromCents($cents),
    );
    $original = $purchase(1, 1, 'A1', 1_000);

    expect($original->isSameAs($purchase(1, 1, 'A1', 1_000)))->toBeTrue()
        ->and($original->isSameAs($purchase(1, 1, 'A1', 1_001)))->toBeFalse()
        ->and($original->isSameAs($purchase(1, 2, 'A1', 1_000)))->toBeFalse()
        ->and($original->isSameAs($purchase(2, 1, 'A1', 1_000)))->toBeFalse()
        ->and($original->isSameAs($purchase(1, 1, 'a1', 1_000)))->toBeFalse();
});

it('adds a credit to the balance and takes every other kind away', function (EntryKind $kind, int $signed): void {
    $purchase = Purchase::of(new CompanyId(1), new CustomerId(1), PurchaseReference::from('A1'), Money::fromCents(1_000));

    expect(new NewLedgerEntry($kind, Money::fromCents(25), $purchase, new DateTimeImmutable)->signedCents())->toBe($signed);
})->with([
    'credit' => [EntryKind::Credit, 25],
    'debit' => [EntryKind::Debit, -25],
    'expiry' => [EntryKind::Expiry, -25],
    'reversal' => [EntryKind::Reversal, -25],
]);

it('credits the cashback of a purchase', function (): void {
    $purchase = Purchase::of(new CompanyId(1), new CustomerId(1), PurchaseReference::from('A1'), Money::fromCents(1_000));
    $at = new DateTimeImmutable('2026-12-16 10:00:00');

    $entry = NewLedgerEntry::cashbackFor($purchase, Money::fromCents(25), $at);

    expect($entry)->toEqual(new NewLedgerEntry(EntryKind::Credit, Money::fromCents(25), $purchase, $at));
});

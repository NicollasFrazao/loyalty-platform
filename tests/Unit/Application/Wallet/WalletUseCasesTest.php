<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\LevelReached;
use App\Domain\CheckIn\Levels;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\CustomerNotFound;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Money;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyStatus;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleDisabled;
use App\Domain\Tenancy\Subscription;
use App\Domain\Wallet\EntryKind;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\LedgerEntry;
use App\Domain\Wallet\PurchaseReferenceReused;
use Tests\Support\Wallet\WalletKit;

/**
 * Builds a ladder on spend: Bronze for everyone (1%), Silver from 100.00 spent (5%).
 *
 * @throws InvalidCheckInRules when the levels are refused, which these never are.
 * @throws InvalidName when a name is refused, which none is.
 */
function spendLadder(): Levels
{
    return new Levels(
        LevelBasis::Spend,
        new Level(Name::from('Bronze'), 0, CashbackRate::fromBasisPoints(100)),
        new Level(Name::from('Silver'), 10_000, CashbackRate::fromBasisPoints(500)),
    );
}

it('credits the cashback of the customer\'s level and counts the purchase as spend', function (): void {
    $kit = new WalletKit;
    $kit->checkIns->rules->saveLevels(new CompanyId(1), spendLadder());

    $entry = $kit->creditCashback()->handle($kit->operatorOf(1), WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 4_999));

    expect($entry->entry->kind)->toBe(EntryKind::Credit)
        ->and($entry->entry->amount)->toEqual(Money::fromCents(49))
        ->and($entry->entry->purchase->customer)->toEqual(new CustomerId(1))
        ->and($entry->entry->at)->toEqual(new DateTimeImmutable('2026-11-25 12:00:00'))
        ->and($kit->balance(1, 1))->toBe(49)
        ->and($kit->spent(1, 1))->toBe(4_999)
        ->and($kit->balance(1, 2))->toBe(0)
        ->and($kit->spent(1, 2))->toBe(0);
});

it('credits at the level the customer had before the purchase, and the purchase lifts the next one', function (): void {
    $kit = new WalletKit;
    $kit->checkIns->rules->saveLevels(new CompanyId(1), spendLadder());
    $credit = $kit->creditCashback();
    $operator = $kit->operatorOf(1);

    $first = $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 15_000));
    $second = $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, 'NF-2', 1_000));

    expect($first->entry->amount->cents)->toBe(150)
        ->and($second->entry->amount->cents)->toBe(50)
        ->and($kit->balance(1, 1))->toBe(200)
        ->and($kit->spent(1, 1))->toBe(16_000)
        ->and(array_map(static fn (LevelReached $event): string => $event->level->name->value, $kit->checkIns->events->of(LevelReached::class)))
        ->toBe(['Silver']);
});

it('records a purchase below every level as a credit of nothing, so it is never credited again', function (): void {
    $kit = new WalletKit;
    $credit = $kit->creditCashback();
    $operator = $kit->operatorOf(1);

    $entry = $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 2_000));
    $replay = $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 2_000));

    expect($entry->entry->amount)->toEqual(Money::zero())
        ->and($replay->id)->toEqual($entry->id)
        ->and($kit->ledger->count())->toBe(1)
        ->and($kit->spent(1, 1))->toBe(2_000);
});

it('answers a purchase sent again with its first entry, and credits and counts nothing more', function (): void {
    $kit = new WalletKit;
    $kit->checkIns->rules->saveLevels(new CompanyId(1), spendLadder());
    $credit = $kit->creditCashback();
    $operator = $kit->operatorOf(1);
    $first = $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 15_000));
    $kit->checkIns->customers->clock->advance('PT5M');

    $replay = $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, ' NF-1 ', 15_000));

    expect($replay)->toEqual($first)
        ->and($kit->ledger->count())->toBe(1)
        ->and($kit->balance(1, 1))->toBe(150)
        ->and($kit->spent(1, 1))->toBe(15_000)
        ->and($kit->checkIns->events->of(LevelReached::class))->toHaveCount(1);
});

it('refuses another purchase under a reference the company already recorded', function (string $phone, int $cents): void {
    $kit = new WalletKit;
    $kit->checkIns->customers->following->follow(new CustomerId(2), new CompanyId(1), $kit->checkIns->customers->clock->now());
    $credit = $kit->creditCashback();
    $operator = $kit->operatorOf(1);
    $credit->handle($operator, WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 1_000));

    expect(static fn (): LedgerEntry => $credit->handle($operator, WalletKit::purchase($phone, 'NF-1', $cents)))
        ->toThrow(PurchaseReferenceReused::class, 'Company 1 already recorded another purchase as "NF-1".');
    expect($kit->ledger->count())->toBe(1)
        ->and($kit->spent(1, 1))->toBe(1_000)
        ->and($kit->spent(2, 1))->toBe(0);
})->with([
    'another amount' => [WalletKit::FOLLOWER, 1_001],
    'another customer' => [WalletKit::STRANGER, 1_000],
]);

it('lets two companies use the same reference', function (): void {
    $kit = new WalletKit;
    $credit = $kit->creditCashback();

    $credit->handle($kit->operatorOf(1), WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 1_000));
    $credit->handle($kit->operatorOf(2), WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 3_000));

    expect($kit->ledger->count())->toBe(2)
        ->and($kit->spent(1, 1))->toBe(1_000)
        ->and($kit->spent(1, 2))->toBe(3_000);
});

it('refuses an unknown customer, one who does not follow the company, and a purchase of nothing', function (string $phone, int $cents, string $error): void {
    $kit = new WalletKit;

    expect(static fn (): LedgerEntry => $kit->creditCashback()->handle($kit->operatorOf(1), WalletKit::purchase($phone, 'NF-1', $cents)))
        ->toThrow($error);
    expect($kit->ledger->count())->toBe(0);
})->with([
    'unknown phone' => ['+5531999998888', 1_000, CustomerNotFound::class],
    'not following' => [WalletKit::STRANGER, 1_000, CompanyNotFollowed::class],
    'nothing paid' => [WalletKit::FOLLOWER, 0, InvalidPurchase::class],
]);

it('refuses while the company has cashback off or is suspended', function (): void {
    $kit = new WalletKit;
    $companies = $kit->checkIns->customers->tenancy->companies;
    $companies->save($companies->get(new CompanyId(1))->disable(Module::Cashback));
    $harbour = $companies->get(new CompanyId(2));
    $companies->save(new Company($harbour->id, $harbour->name, new Subscription($harbour->plan, CompanyStatus::Suspended), ...$harbour->modules()));
    $credit = $kit->creditCashback();

    expect(static fn (): LedgerEntry => $credit->handle($kit->operatorOf(1), WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 1_000)))
        ->toThrow(ModuleDisabled::class);
    expect(static fn (): LedgerEntry => $credit->handle($kit->operatorOf(2), WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 1_000)))
        ->toThrow(CompanySuspended::class);
    expect($kit->ledger->count())->toBe(0);
});

<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\Role;
use App\Infrastructure\Persistence\Eloquent\CompanyCustomerRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyModuleRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CustomerRecord;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;

/*
 * The counter over HTTP, on MySQL: any staff member of a company with cashback on records a
 * purchase of a customer who follows it, the wallet is credited once per reference, and another
 * company's URL is not found.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    travelTo(new DateTimeImmutable('2026-12-16 10:00:00'));
});

/**
 * Creates an active company with cashback on, whose levels count spend: Bronze for everyone (1%) and
 * Silver from 100.00 (5%).
 *
 * @throws InvalidIdentifier when the company has no stored id.
 * @throws InvalidCheckInRules when the levels are refused, which these never are.
 * @throws InvalidName when a level's name is refused, which none is.
 */
function cashbackCompany(string $name = 'Corner Bar'): CompanyRecord
{
    $company = CompanyRecord::factory()->create(['name' => $name]);
    CompanyModuleRecord::query()->create(['company_id' => $company->id, 'module' => Module::Cashback->value]);
    app(LoyaltyRules::class)->saveLevels(new CompanyId($company->id), new Levels(
        LevelBasis::Spend,
        new Level(Name::from('Bronze'), 0, CashbackRate::fromBasisPoints(100)),
        new Level(Name::from('Silver'), 10_000, CashbackRate::fromBasisPoints(500)),
    ));

    return $company;
}

/**
 * Creates a customer with the phone, who follows the companies given.
 */
function shopper(string $phone, CompanyRecord ...$follows): CustomerRecord
{
    $customer = new CustomerRecord;
    $customer->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

    foreach ($follows as $company) {
        CompanyCustomerRecord::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'followed_at' => now()]);
    }

    return $customer;
}

/**
 * Returns the path of the company's purchases.
 */
function purchasesOf(CompanyRecord $company): string
{
    return "/back-office/companies/{$company->id}/purchases";
}

/**
 * Lists the amounts of the customer's entries at the company, in cents and in the order appended.
 *
 * @return list<int>
 */
function ledgerOf(CustomerRecord $customer, CompanyRecord $company): array
{
    return array_values(array_map(
        static fn (mixed $cents): int => is_numeric($cents) ? (int) $cents : 0,
        DB::table('wallet_entries')
            ->join('wallets', 'wallets.id', '=', 'wallet_entries.wallet_id')
            ->where('wallets.customer_id', $customer->id)
            ->where('wallets.company_id', $company->id)
            ->orderBy('wallet_entries.id')
            ->pluck('wallet_entries.amount_cents')
            ->all(),
    ));
}

it('lets every role record a purchase, credits the level before it and counts it as spend', function (Role $role): void {
    $company = cashbackCompany();
    $customer = shopper('+5511912345678', $company);
    $staff = User::factory()->memberOf($company, $role)->create();

    actingAs($staff)->get(purchasesOf($company))->assertOk()
        ->assertSee('action="'.url(purchasesOf($company)).'"', false)
        ->assertSee('Record purchase')
        ->assertSee('href="'.url(purchasesOf($company)).'"', false);
    actingAs($staff)->post(purchasesOf($company), ['phone' => '+55 11 91234-5678', 'reference' => 'NF-1', 'amount' => '150'])
        ->assertStatus(303)->assertRedirect(purchasesOf($company))
        ->assertSessionHas('status', 'Purchase recorded: 1.50 credited as cashback.');
    actingAs($staff)->post(purchasesOf($company), ['phone' => '+5511912345678', 'reference' => 'NF-2', 'amount' => '10.5'])
        ->assertStatus(303)->assertSessionHas('status', 'Purchase recorded: 0.52 credited as cashback.');

    expect(ledgerOf($customer, $company))->toBe([150, 52])
        ->and(DB::table('standings')->where('customer_id', $customer->id)->value('spent_cents'))->toEqual(16_050);
})->with([Role::Owner, Role::Manager, Role::Operator]);

it('credits a purchase sent again once, and refuses another purchase under its reference', function (): void {
    $company = cashbackCompany();
    $customer = shopper('+5511912345678', $company);
    shopper('+5521987654321', $company);
    $staff = User::factory()->memberOf($company)->create();
    $form = ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => '20.00'];

    actingAs($staff)->post(purchasesOf($company), $form)->assertStatus(303)->assertSessionHas('status', 'Purchase recorded: 0.20 credited as cashback.');
    actingAs($staff)->post(purchasesOf($company), $form)->assertStatus(303)->assertSessionHas('status', 'Purchase recorded: 0.20 credited as cashback.');
    actingAs($staff)->from(purchasesOf($company))->post(purchasesOf($company), [...$form, 'amount' => '20.01'])
        ->assertSessionHasErrors(['reference' => 'This reference was recorded with another customer or amount.']);
    actingAs($staff)->from(purchasesOf($company))->post(purchasesOf($company), [...$form, 'phone' => '+5521987654321'])
        ->assertSessionHasErrors(['reference' => 'This reference was recorded with another customer or amount.']);

    expect(ledgerOf($customer, $company))->toBe([20])
        ->and(DB::table('wallet_entries')->count())->toBe(1)
        ->and(DB::table('standings')->where('customer_id', $customer->id)->value('spent_cents'))->toEqual(2_000);
});

it('refuses each value it cannot accept, on its field', function (string $field, string $value, string $message): void {
    $company = cashbackCompany();
    shopper('+5511912345678', $company);
    shopper('+5521987654321');
    $staff = User::factory()->memberOf($company)->create();
    $form = ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => '20.00'];

    actingAs($staff)->from(purchasesOf($company))->post(purchasesOf($company), [...$form, $field => $value])
        ->assertSessionHasErrors([$field => $message]);

    expect(DB::table('wallet_entries')->exists())->toBeFalse();
})->with([
    'unknown customer' => ['phone', '+5531999998888', 'No customer signs in with this phone.'],
    'customer who does not follow' => ['phone', '+5521987654321', 'This customer does not follow the company.'],
    'not a phone' => ['phone', '12345', 'Type the phone with its country code, such as +55 11 91234-5678.'],
    'reference with a space' => ['reference', 'NF 1', 'Type a reference of up to 64 characters, without spaces.'],
    'nothing paid' => ['amount', '0.00', 'Type an amount of at least 0.01.'],
]);

it('refuses an amount that is not money', function (string $amount): void {
    $company = cashbackCompany();
    shopper('+5511912345678', $company);
    $staff = User::factory()->memberOf($company)->create();

    actingAs($staff)->from(purchasesOf($company))
        ->post(purchasesOf($company), ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => $amount])
        ->assertSessionHasErrors('amount');
})->with(['-1', '1.234', '1,50', 'ten', '1000000000']);

it('answers 403 while the company has cashback off or is suspended', function (): void {
    $company = cashbackCompany();
    shopper('+5511912345678', $company);
    $staff = User::factory()->memberOf($company)->create();
    $form = ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => '20.00'];

    $company->update(['status' => 'suspended']);
    actingAs($staff)->post(purchasesOf($company), $form)->assertForbidden();
    $company->update(['status' => 'active']);
    CompanyModuleRecord::query()->where('company_id', $company->id)->delete();
    actingAs($staff)->post(purchasesOf($company), $form)->assertForbidden();
    actingAs($staff)->get(purchasesOf($company))->assertForbidden();
    actingAs($staff)->get("/back-office/companies/{$company->id}/staff")->assertOk()->assertDontSee('href="'.url(purchasesOf($company)).'"', false);

    expect(DB::table('wallet_entries')->exists())->toBeFalse();
});

it('answers 404 on the purchases of a company the person is not on, whatever the request carries', function (): void {
    $a = cashbackCompany();
    $b = cashbackCompany('Harbour Café');
    $customer = shopper('+5511912345678', $a, $b);
    $staffOfA = User::factory()->memberOf($a)->create();

    actingAs($staffOfA)->get(purchasesOf($b))->assertNotFound();
    actingAs($staffOfA)->post(purchasesOf($b), ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => '20.00'])->assertNotFound();
    actingAs($staffOfA)->post('/back-office/companies/999/purchases', ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => '20.00'])->assertNotFound();
    actingAs($staffOfA)->post(purchasesOf($a), ['phone' => '+5511912345678', 'reference' => 'NF-1', 'amount' => '20.00', 'company_id' => $b->id])
        ->assertStatus(303);

    expect(ledgerOf($customer, $a))->toBe([20])
        ->and(ledgerOf($customer, $b))->toBe([]);
});

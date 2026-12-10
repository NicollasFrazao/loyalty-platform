<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\CheckInRecorded;
use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\Confirmation;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\Geofence;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\LevelReached;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyStatus;
use App\Domain\Tenancy\Module;
use App\Infrastructure\Persistence\Eloquent\CompanyCustomerRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyModuleRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CustomerRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;

/*
 * The customer's check-ins and level over HTTP, on MySQL: the gate (company active, module on,
 * followed), the cooldown and the geofence, and the level and cashback that confirmed check-ins
 * reach.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    travelTo(new DateTimeImmutable('2026-11-25 12:00:00'));
});

/**
 * Creates an active company that takes check-ins.
 */
function checkInCompany(): CompanyRecord
{
    $company = CompanyRecord::factory()->create(['name' => 'Corner Bar']);
    CompanyModuleRecord::query()->create(['company_id' => $company->id, 'module' => Module::CheckIn->value]);

    return $company;
}

/**
 * Creates a customer, signed in to the API, who follows the companies given.
 */
function signedInCustomer(CompanyRecord ...$follows): CustomerRecord
{
    $customer = new CustomerRecord;
    $customer->forceFill(['phone' => '+5511912345678', 'phone_verified_at' => now()])->save();

    foreach ($follows as $company) {
        CompanyCustomerRecord::query()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'followed_at' => now()]);
    }

    Sanctum::actingAs($customer);

    return $customer;
}

/**
 * Sets the company's rules and levels, as its owner would.
 *
 * @throws InvalidIdentifier when the company has no stored id.
 * @throws InvalidCheckInRules when the default levels are refused, which they never are.
 */
function loyaltyRulesOf(CompanyRecord $company, CheckInRules $rules, ?Levels $levels = null): void
{
    app(LoyaltyRules::class)->saveCheckInRules(new CompanyId($company->id), $rules);
    app(LoyaltyRules::class)->saveLevels(new CompanyId($company->id), $levels ?? Levels::none());
}

it('checks a customer in, counts it and shows the level and cashback it reached', function (): void {
    Event::fake([CheckInRecorded::class, LevelReached::class]);
    $company = checkInCompany();
    signedInCustomer($company);
    loyaltyRulesOf($company, new CheckInRules, new Levels(
        LevelBasis::CheckIns,
        new Level(Name::from('Bronze'), 1, CashbackRate::fromBasisPoints(100)),
        new Level(Name::from('Silver'), 3, CashbackRate::fromBasisPoints(250)),
    ));

    getJson("/api/v1/me/followed-companies/{$company->id}/level")->assertOk()->assertExactJson([
        'company_id' => $company->id,
        'basis' => 'check_ins',
        'check_ins' => 0,
        'spent_cents' => 0,
        'level' => null,
        'cashback_basis_points' => 0,
    ]);

    $id = postJson("/api/v1/me/followed-companies/{$company->id}/check-ins")->assertCreated()
        ->assertJsonPath('company_id', $company->id)
        ->assertJsonPath('status', 'confirmed')
        ->assertJsonPath('checked_in_at', '2026-11-25T12:00:00+00:00')
        ->json('id');

    expect($id)->toBeInt()
        ->and(DB::table('check_ins')->where('id', $id)->value('status'))->toBe('confirmed');
    getJson("/api/v1/me/followed-companies/{$company->id}/level")->assertOk()->assertExactJson([
        'company_id' => $company->id,
        'basis' => 'check_ins',
        'check_ins' => 1,
        'spent_cents' => 0,
        'level' => ['name' => 'Bronze', 'threshold' => 1, 'cashback_basis_points' => 100],
        'cashback_basis_points' => 100,
    ]);
    Event::assertDispatched(CheckInRecorded::class);
    Event::assertDispatched(LevelReached::class, static fn (LevelReached $event): bool => $event->level->name->value === 'Bronze');
});

it('refuses a check-in within the cooldown, and accepts one after it', function (): void {
    $company = checkInCompany();
    signedInCustomer($company);
    loyaltyRulesOf($company, new CheckInRules(cooldownMinutes: 60));
    postJson("/api/v1/me/followed-companies/{$company->id}/check-ins")->assertCreated();
    travel(59)->minutes();

    assertProblem(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins"), 409, 'conflict')
        ->assertJsonPath('allowed_from', '2026-11-25T13:00:00+00:00');
    travel(1)->minutes();
    postJson("/api/v1/me/followed-companies/{$company->id}/check-ins")->assertCreated();

    expect(DB::table('check_ins')->count())->toBe(2)
        ->and(DB::table('standings')->value('check_ins'))->toBe(2);
});

it('takes a check-in only from inside the geofence, and leaves it pending when staff confirm', function (): void {
    $company = checkInCompany();
    signedInCustomer($company);
    loyaltyRulesOf($company, new CheckInRules(
        confirmation: Confirmation::ByStaff,
        location: new Geofence(new Coordinates(-23.5616, -46.6559), 100),
    ));

    $missing = invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins"));
    $outside = invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => ['latitude' => -23.6, 'longitude' => -46.6559]]));

    expect($missing['/location'][0] ?? '')->toContain('only with the location of the phone')
        ->and($outside['/location'][0] ?? '')->toContain('which accepts up to 100 meters')
        ->and(invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => ['latitude' => 91, 'longitude' => -46.6559]])))
        ->toHaveKey('/location/latitude')
        ->and(invalidFields(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => ['latitude' => -23.5616]])))
        ->toHaveKey('/location/longitude');
    postJson("/api/v1/me/followed-companies/{$company->id}/check-ins", ['location' => ['latitude' => -23.5617, 'longitude' => -46.6559]])
        ->assertCreated()->assertJsonPath('status', 'pending');

    expect(DB::table('check_ins')->count())->toBe(1)
        ->and(DB::table('check_ins')->first(['latitude', 'longitude']))->toEqual((object) ['latitude' => '-23.561700', 'longitude' => '-46.655900']);
    getJson("/api/v1/me/followed-companies/{$company->id}/level")->assertOk()->assertJsonPath('check_ins', 0);
});

it('lets a customer reach check-ins and levels only at an active company that takes them and that they follow', function (): void {
    $followed = checkInCompany();
    $notFollowed = checkInCompany();
    $suspended = checkInCompany();
    $suspended->update(['status' => CompanyStatus::Suspended->value]);
    $withoutModule = CompanyRecord::factory()->create();
    signedInCustomer($followed, $suspended, $withoutModule);
    $missing = $notFollowed->id + 1000;

    postJson("/api/v1/me/followed-companies/{$followed->id}/check-ins")->assertCreated();
    getJson("/api/v1/me/followed-companies/{$followed->id}/level")->assertOk();

    foreach ([$missing => 404, $suspended->id => 404, $withoutModule->id => 403, $notFollowed->id => 403] as $company => $status) {
        $code = $status === 404 ? 'not_found' : 'forbidden';
        assertProblem(postJson("/api/v1/me/followed-companies/{$company}/check-ins"), $status, $code);
        assertProblem(getJson("/api/v1/me/followed-companies/{$company}/level"), $status, $code);
    }

    expect(DB::table('check_ins')->pluck('company_id')->all())->toBe([$followed->id]);
});

it('asks for a signed-in customer', function (): void {
    $company = checkInCompany();

    assertProblem(postJson("/api/v1/me/followed-companies/{$company->id}/check-ins"), 401, 'unauthenticated');
    assertProblem(getJson("/api/v1/me/followed-companies/{$company->id}/level"), 401, 'unauthenticated');
});

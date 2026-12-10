<?php

declare(strict_types=1);

use App\Domain\Tenancy\Role;
use App\Infrastructure\Persistence\Eloquent\CompanyModuleRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyStaffRecord;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\seed;

/*
 * L1's rule: a staff member reads and changes only the companies they are assigned to, with the role
 * of their assignment there, and modules gate their endpoints. The company is in every back-office
 * URL, and the `acting` middleware answers 404 for one the person is not on (ADR 0007).
 */
uses(RefreshDatabase::class);

/**
 * Creates a staff member on the company's staff with the role, signing in with the password
 * "password".
 */
function staffOf(CompanyRecord $company, Role $role, string $email): User
{
    return User::factory()->memberOf($company, $role)->create(['email' => $email]);
}

/**
 * Creates two companies, A on the Starter plan and B on the Complete one.
 *
 * @return array{CompanyRecord, CompanyRecord}
 */
function twoCompanies(): array
{
    return [
        CompanyRecord::factory()->create(['name' => 'Corner Bar', 'plan' => 'starter']),
        CompanyRecord::factory()->create(['name' => 'Harbour Café', 'plan' => 'complete']),
    ];
}

/**
 * Returns the path of a company's back-office page, `$rest` after it.
 */
function at(CompanyRecord $company, string $rest = ''): string
{
    return "/back-office/companies/{$company->id}{$rest}";
}

/**
 * Lists the emails on the company's staff, sorted.
 *
 * @return list<string>
 */
function staffEmails(CompanyRecord $company): array
{
    return array_values(User::query()
        ->whereIn('id', CompanyStaffRecord::query()->where('company_id', $company->id)->select('user_id'))
        ->orderBy('email')
        ->get()
        ->map(static fn (User $user): string => $user->email)
        ->all());
}

it('signs a staff member in, straight to their only company, and refuses a wrong password', function (): void {
    [$a] = twoCompanies();
    staffOf($a, Role::Owner, 'owner@a.example');

    post('/back-office/login', ['email' => 'OWNER@a.example', 'password' => 'password'])->assertStatus(303)->assertRedirect('/back-office');
    get('/back-office')->assertStatus(303)->assertRedirect(at($a));
    get(at($a))->assertOk()->assertSee('Corner Bar')->assertSee('Plan: starter');
    post('/back-office/logout')->assertStatus(303)->assertRedirect('/back-office/login');
    post('/back-office/login', ['email' => 'owner@a.example', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'The email or the password is wrong.']);
});

it('lists the companies of a person on several staffs, and shows each company only itself', function (): void {
    [$a, $b] = twoCompanies();
    $ana = staffOf($a, Role::Operator, 'ana@both.example');
    CompanyStaffRecord::query()->forceCreate(['company_id' => $b->id, 'user_id' => $ana->id, 'role' => 'owner']);
    staffOf($a, Role::Owner, 'owner@a.example');
    staffOf($b, Role::Manager, 'manager@b.example');

    actingAs($ana)->get('/back-office')->assertOk()->assertSeeInOrder(['Corner Bar', 'Harbour Café'])
        ->assertSee('href="'.url(at($a)).'"', false)
        ->assertSee('href="'.url(at($b)).'"', false);
    actingAs($ana)->get(at($a, '/staff'))->assertOk()->assertSee('Corner Bar')->assertDontSee('Harbour Café')
        ->assertSee('owner@a.example')->assertDontSee('manager@b.example')
        ->assertDontSee('Add staff member');
    actingAs($ana)->get(at($b, '/staff'))->assertOk()->assertSee('Harbour Café')->assertDontSee('Corner Bar')
        ->assertSee('manager@b.example')->assertDontSee('owner@a.example')
        ->assertSee('Add staff member');
});

it('follows the role of the assignment at each company', function (): void {
    [$a, $b] = twoCompanies();
    $ana = staffOf($a, Role::Operator, 'ana@both.example');
    CompanyStaffRecord::query()->forceCreate(['company_id' => $b->id, 'user_id' => $ana->id, 'role' => 'owner']);
    $operatorA = staffOf($a, Role::Operator, 'operator@a.example');
    $operatorB = staffOf($b, Role::Operator, 'operator@b.example');

    actingAs($ana)->put(at($a, '/modules/check_in'), ['enabled' => 1])->assertForbidden();
    actingAs($ana)->delete(at($a, "/staff/{$operatorA->id}"))->assertForbidden();
    actingAs($ana)->put(at($b, '/modules/check_in'), ['enabled' => 1])->assertStatus(303)->assertRedirect(at($b));
    actingAs($ana)->delete(at($b, "/staff/{$operatorB->id}"))->assertStatus(303)->assertRedirect(at($b, '/staff'));

    expect(CompanyModuleRecord::query()->pluck('company_id')->all())->toEqual([$b->id])
        ->and(staffEmails($a))->toBe(['ana@both.example', 'operator@a.example'])
        ->and(staffEmails($b))->toBe(['ana@both.example']);
});

it('answers 404 on every back-office route of a company the person is not on', function (string $method, string $rest): void {
    [$a, $b] = twoCompanies();
    $ownerA = staffOf($a, Role::Owner, 'owner@a.example');
    $operatorB = staffOf($b, Role::Operator, 'operator@b.example');
    $form = ['name' => 'Intruder', 'email' => 'intruder@x.example', 'role' => 'owner', 'password' => 'correct horse', 'password_confirmation' => 'correct horse', 'enabled' => 1];
    $rest = str_replace('{member}', (string) $operatorB->id, $rest);

    actingAs($ownerA)->call($method, at($b, $rest), $form)->assertNotFound();
    actingAs($ownerA)->call($method, '/back-office/companies/999'.$rest, $form)->assertNotFound();

    expect(staffEmails($b))->toBe(['operator@b.example'])
        ->and(User::query()->where('email', 'intruder@x.example')->exists())->toBeFalse()
        ->and(CompanyModuleRecord::query()->exists())->toBeFalse();
})->with([
    'modules page' => ['GET', ''],
    'module switch' => ['PUT', '/modules/check_in'],
    'staff page' => ['GET', '/staff'],
    'new staff member' => ['POST', '/staff'],
    'staff removal' => ['DELETE', '/staff/{member}'],
    'role change' => ['PATCH', '/staff/{member}'],
]);

it('does not let company A remove company B\'s staff, or add to B, whatever the request carries', function (): void {
    [$a, $b] = twoCompanies();
    $ownerA = staffOf($a, Role::Owner, 'owner@a.example');
    $operatorB = staffOf($b, Role::Operator, 'operator@b.example');

    actingAs($ownerA)->delete(at($a, "/staff/{$operatorB->id}"))->assertNotFound();
    actingAs($ownerA)->patch(at($a, "/staff/{$operatorB->id}"), ['role' => 'owner'])->assertNotFound();
    actingAs($ownerA)->get(at($a, "/staff?company_id={$b->id}"))->assertOk()->assertDontSee('operator@b.example');
    actingAs($ownerA)->post(at($a, '/staff'), [
        'name' => 'Bia', 'email' => 'bia@x.example', 'role' => 'owner',
        'password' => 'correct horse', 'password_confirmation' => 'correct horse',
        'company_id' => $b->id,
    ])->assertStatus(303)->assertRedirect(at($a, '/staff'));

    expect(staffEmails($a))->toBe(['bia@x.example', 'owner@a.example'])
        ->and(staffEmails($b))->toBe(['operator@b.example'])
        ->and(CompanyStaffRecord::query()->where('user_id', $operatorB->id)->sole()->role)->toBe('operator');
});

it('lets the owner add and remove staff, within the plan and never themselves', function (): void {
    [$a] = twoCompanies();
    $owner = staffOf($a, Role::Owner, 'owner@a.example');
    $form = ['role' => 'operator', 'password' => 'correct horse', 'password_confirmation' => 'correct horse'];

    actingAs($owner)->post(at($a, '/staff'), [...$form, 'name' => 'Bia', 'email' => 'bia@a.example'])->assertStatus(303)->assertRedirect(at($a, '/staff'));
    actingAs($owner)->post(at($a, '/staff'), [...$form, 'name' => 'Caio', 'email' => 'caio@a.example']);
    actingAs($owner)->from(at($a, '/staff'))->post(at($a, '/staff'), [...$form, 'name' => 'Dani', 'email' => 'dani@a.example'])
        ->assertSessionHasErrors(['email' => 'Your plan allows no more staff members.']);
    actingAs($owner)->delete(at($a, "/staff/{$owner->id}"))->assertForbidden();

    $bia = User::query()->where('email', 'bia@a.example')->sole();
    actingAs($owner)->delete(at($a, "/staff/{$bia->id}"))->assertStatus(303)->assertRedirect(at($a, '/staff'));

    expect(staffEmails($a))->toBe(['caio@a.example', 'owner@a.example']);
});

it('adds an existing account to a second company with its own password, and counts the limit per company', function (): void {
    [$a, $b] = twoCompanies();
    $ownerA = staffOf($a, Role::Owner, 'owner@a.example');
    staffOf($a, Role::Operator, 'bia@a.example');
    staffOf($a, Role::Operator, 'caio@a.example');
    $ownerB = staffOf($b, Role::Owner, 'owner@b.example');
    $form = ['name' => 'Someone Else', 'role' => 'manager', 'password' => 'another password', 'password_confirmation' => 'another password'];

    actingAs($ownerB)->post(at($b, '/staff'), [...$form, 'email' => 'BIA@a.example'])->assertStatus(303)->assertRedirect(at($b, '/staff'));
    actingAs($ownerB)->from(at($b, '/staff'))->post(at($b, '/staff'), [...$form, 'email' => 'bia@a.example'])
        ->assertSessionHasErrors(['email' => 'This person is already on the staff.']);
    actingAs($ownerA)->from(at($a, '/staff'))->post(at($a, '/staff'), [...$form, 'email' => 'owner@b.example'])
        ->assertSessionHasErrors(['email' => 'Your plan allows no more staff members.']);

    $bia = User::query()->where('email', 'bia@a.example')->sole();

    expect(User::query()->count())->toBe(4)
        ->and($bia->name)->not->toBe('Someone Else')
        ->and(Hash::check('password', $bia->password))->toBeTrue()
        ->and(CompanyStaffRecord::query()->where('user_id', $bia->id)->orderBy('company_id')->pluck('role')->all())->toBe(['operator', 'manager'])
        ->and(staffEmails($b))->toBe(['bia@a.example', 'owner@b.example']);
});

it('removes an assignment only, and a person on no staff cannot sign in', function (): void {
    [$a, $b] = twoCompanies();
    $ownerA = staffOf($a, Role::Owner, 'owner@a.example');
    $ownerB = staffOf($b, Role::Owner, 'owner@b.example');
    $bia = staffOf($a, Role::Operator, 'bia@both.example');
    CompanyStaffRecord::query()->forceCreate(['company_id' => $b->id, 'user_id' => $bia->id, 'role' => 'manager']);

    actingAs($ownerA)->delete(at($a, "/staff/{$bia->id}"))->assertStatus(303);

    expect(User::query()->whereKey($bia->id)->exists())->toBeTrue()
        ->and(staffEmails($b))->toBe(['bia@both.example', 'owner@b.example']);

    actingAs($bia)->get('/back-office')->assertStatus(303)->assertRedirect(at($b));
    actingAs($bia)->get(at($a))->assertNotFound();
    actingAs($ownerB)->delete(at($b, "/staff/{$bia->id}"))->assertStatus(303);
    actingAs($bia)->get('/back-office')->assertOk()->assertSee('You are on no company&#039;s staff.', false);
    post('/back-office/logout');
    post('/back-office/login', ['email' => 'bia@both.example', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'The email or the password is wrong.']);

    expect(User::query()->whereKey($bia->id)->exists())->toBeTrue();
});

/**
 * Returns the role of the person's assignment to the company.
 */
function roleAt(CompanyRecord $company, User $member): string
{
    return CompanyStaffRecord::query()->where('company_id', $company->id)->where('user_id', $member->id)->sole()->role;
}

it('lets only the owner change a role, at the company in the URL only', function (): void {
    [$a, $b] = twoCompanies();
    $owner = staffOf($a, Role::Owner, 'owner@a.example');
    $manager = staffOf($a, Role::Manager, 'manager@a.example');
    $operator = staffOf($a, Role::Operator, 'operator@a.example');
    $bia = staffOf($a, Role::Operator, 'bia@both.example');
    CompanyStaffRecord::query()->forceCreate(['company_id' => $b->id, 'user_id' => $bia->id, 'role' => 'operator']);

    actingAs($owner)->get(at($a, '/staff'))->assertOk()
        ->assertSee('action="'.url(at($a, "/staff/{$bia->id}")).'"', false)
        ->assertSee('name="_method" value="PATCH"', false)
        ->assertSee('Change role');
    actingAs($manager)->get(at($a, '/staff'))->assertOk()->assertDontSee('Change role');
    actingAs($owner)->patch(at($a, "/staff/{$bia->id}"), ['role' => 'manager'])
        ->assertStatus(303)->assertRedirect(at($a, '/staff'))->assertSessionHas('status', 'Role changed.');
    actingAs($manager)->patch(at($a, "/staff/{$operator->id}"), ['role' => 'owner'])->assertForbidden();
    actingAs($operator)->patch(at($a, "/staff/{$operator->id}"), ['role' => 'owner'])->assertForbidden();
    actingAs($owner)->from(at($a, '/staff'))->patch(at($a, "/staff/{$operator->id}"), ['role' => 'king'])->assertSessionHasErrors('role');
    actingAs($owner)->patch(at($a, '/staff/999'), ['role' => 'manager'])->assertNotFound();

    expect(roleAt($a, $bia))->toBe('manager')
        ->and(roleAt($b, $bia))->toBe('operator')
        ->and(roleAt($a, $manager))->toBe('manager')
        ->and(roleAt($a, $operator))->toBe('operator');
});

it('never demotes the company\'s only owner, the owner themselves included', function (): void {
    [$a] = twoCompanies();
    $owner = staffOf($a, Role::Owner, 'owner@a.example');
    $manager = staffOf($a, Role::Manager, 'manager@a.example');

    actingAs($owner)->patch(at($a, "/staff/{$owner->id}"), ['role' => 'manager'])->assertForbidden();
    actingAs($owner)->patch(at($a, "/staff/{$owner->id}"), ['role' => 'owner'])->assertStatus(303);

    expect(roleAt($a, $owner))->toBe('owner');

    actingAs($owner)->patch(at($a, "/staff/{$manager->id}"), ['role' => 'owner'])->assertStatus(303);
    actingAs($owner)->patch(at($a, "/staff/{$owner->id}"), ['role' => 'operator'])->assertStatus(303)->assertRedirect(at($a, '/staff'));
    actingAs($manager)->patch(at($a, "/staff/{$manager->id}"), ['role' => 'manager'])->assertForbidden();

    expect(roleAt($a, $owner))->toBe('operator')
        ->and(roleAt($a, $manager))->toBe('owner');
});

it('refuses each value it cannot accept, on its field', function (string $field, string $value, string $message): void {
    [$a] = twoCompanies();
    $owner = staffOf($a, Role::Owner, 'owner@a.example');
    $form = ['name' => 'Bia', 'email' => 'bia@a.example', 'role' => 'operator', 'password' => 'correct horse', 'password_confirmation' => 'correct horse'];
    $form[$field] = $value;

    if ($field === 'password') {
        $form['password_confirmation'] = $value;
    }

    actingAs($owner)->from(at($a, '/staff'))->post(at($a, '/staff'), $form)->assertSessionHasErrors([$field => $message]);
})->with([
    ['email', 'bia', 'Type a valid email address.'],
    ['email', 'owner@a.example', 'This person is already on the staff.'],
    ['password', 'short', 'The password needs at least 8 characters and at most 72 bytes.'],
    ['name', str_repeat('a', 101), 'Type a name of up to 100 characters.'],
]);

it('lets only owners manage staff and owners and managers configure modules', function (): void {
    [$a] = twoCompanies();
    staffOf($a, Role::Owner, 'owner@a.example');
    $manager = staffOf($a, Role::Manager, 'manager@a.example');
    $operator = staffOf($a, Role::Operator, 'operator@a.example');

    actingAs($manager)->delete(at($a, "/staff/{$operator->id}"))->assertForbidden();
    actingAs($manager)->put(at($a, '/modules/check_in'), ['enabled' => 1])->assertStatus(303)->assertRedirect(at($a));
    actingAs($operator)->put(at($a, '/modules/cashback'), ['enabled' => 1])->assertForbidden();
    actingAs($manager)->from(at($a))->put(at($a, '/modules/memberships'), ['enabled' => 1])
        ->assertSessionHasErrors(['module' => 'Your plan does not include this module.']);
    actingAs($manager)->put(at($a, '/modules/teleport'), ['enabled' => 1])->assertNotFound();

    expect(CompanyModuleRecord::query()->where('company_id', $a->id)->pluck('module')->all())->toBe(['check_in']);
});

it('answers a module\'s routes only while the company has it enabled and is active', function (): void {
    Route::middleware(['web', 'auth', 'acting', 'module:vouchers'])
        ->get('/back-office/companies/{company}/vouchers-probe', static fn (): string => 'vouchers');
    [$a, $b] = twoCompanies();
    $ana = staffOf($a, Role::Owner, 'ana@both.example');
    CompanyStaffRecord::query()->forceCreate(['company_id' => $b->id, 'user_id' => $ana->id, 'role' => 'operator']);
    CompanyModuleRecord::query()->create(['company_id' => $b->id, 'module' => 'vouchers']);

    actingAs($ana)->get(at($a, '/vouchers-probe'))->assertForbidden();
    actingAs($ana)->get(at($b, '/vouchers-probe'))->assertOk()->assertSee('vouchers');

    $b->update(['status' => 'suspended']);

    actingAs($ana)->get(at($b, '/vouchers-probe'))->assertForbidden();
});

it('sends a guest to sign in, and a signed-in staff member away from the sign-in page', function (): void {
    [$a] = twoCompanies();
    $owner = staffOf($a, Role::Owner, 'owner@a.example');

    get(at($a, '/staff'))->assertRedirect('/back-office/login');
    get('/back-office')->assertRedirect('/back-office/login');
    actingAs($owner)->get('/back-office/login')->assertRedirect('/back-office');
});

it('seeds two companies with an owner, a manager and an operator each, once', function (): void {
    seed();
    seed();

    $owner = User::query()->where('email', 'owner@corner-bar.example')->sole();

    expect(CompanyRecord::query()->pluck('name')->all())->toBe(['Corner Bar', 'Harbour Café'])
        ->and(User::query()->count())->toBe(6)
        ->and(CompanyStaffRecord::query()->count())->toBe(6)
        ->and(CompanyStaffRecord::query()->where('user_id', $owner->id)->sole()->role)->toBe('owner');
});

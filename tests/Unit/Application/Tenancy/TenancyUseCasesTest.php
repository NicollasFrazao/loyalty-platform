<?php

declare(strict_types=1);

use App\Application\Tenancy\ActingStaff;
use App\Application\Tenancy\AddStaffMember;
use App\Application\Tenancy\ChangeStaffRole;
use App\Application\Tenancy\ConfigureModules;
use App\Application\Tenancy\IdentifyStaff;
use App\Application\Tenancy\ListCompanies;
use App\Application\Tenancy\ListStaff;
use App\Application\Tenancy\RemoveStaffMember;
use App\Application\Tenancy\SignIn;
use App\Application\Tenancy\StaffInput;
use App\Domain\Tenancy\AlreadyOnStaff;
use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\EmailAddress;
use App\Domain\Tenancy\InvalidCredentials;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleNotInPlan;
use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffField;
use App\Domain\Tenancy\StaffLimitReached;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use Tests\Support\Tenancy\TenancyKit;

/**
 * Lists the emails of the staff members of the assignments.
 *
 * @param  list<Assignment>  $assignments  The assignments to read.
 * @return list<string>
 */
function emails(array $assignments): array
{
    return array_map(static fn (Assignment $assignment): string => $assignment->member->profile->email->value, $assignments);
}

it('signs a staff member in with the email in any case, and refuses the same way otherwise', function (): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(1, Role::Owner, 'owner@corner.example');
    $signIn = new SignIn($kit->staff, $kit->hasher);

    expect($signIn->handle(' OWNER@corner.example', 'correct horse'))->toEqual($owner->assignment->member->id)
        ->and(static fn (): StaffMemberId => $signIn->handle('owner@corner.example', 'wrong horse'))->toThrow(InvalidCredentials::class)
        ->and(static fn (): StaffMemberId => $signIn->handle('nobody@corner.example', 'correct horse'))->toThrow(InvalidCredentials::class)
        ->and(static fn (): StaffMemberId => $signIn->handle('not an email', 'correct horse'))->toThrow(InvalidCredentials::class)
        ->and($kit->hasher->spentChecks)->toBe(2);
});

it('lists, adds and removes only the acting company\'s staff', function (): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(1, Role::Owner, 'owner@corner.example');
    $other = $kit->actAs(2, Role::Owner, 'owner@harbour.example');
    $add = new AddStaffMember($kit->staff, $kit->hasher);

    $id = $add->handle($owner, new StaffInput('Bia', 'bia@corner.example', Role::Operator, 'correct horse'));

    expect(emails(new ListStaff($kit->staff)->handle($owner)))->toBe(['bia@corner.example', 'owner@corner.example'])
        ->and(emails(new ListStaff($kit->staff)->handle($other)))->toBe(['owner@harbour.example'])
        ->and(static fn () => new RemoveStaffMember($kit->staff)->handle($other, $id))->toThrow(StaffMemberNotFound::class);

    new RemoveStaffMember($kit->staff)->handle($owner, $id);

    expect(emails(new ListStaff($kit->staff)->handle($owner)))->toBe(['owner@corner.example']);
});

it('lets only owners manage the staff, and nobody remove themselves', function (): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(1, Role::Owner, 'owner@corner.example');
    $manager = $kit->actAs(1, Role::Manager, 'manager@corner.example');
    $input = new StaffInput('Bia', 'bia@corner.example', Role::Operator, 'correct horse');

    expect(static fn (): StaffMemberId => new AddStaffMember($kit->staff, $kit->hasher)->handle($manager, $input))->toThrow(NotAllowed::class)
        ->and(static fn () => new RemoveStaffMember($kit->staff)->handle($manager, $owner->assignment->member->id))->toThrow(NotAllowed::class)
        ->and(static fn () => new RemoveStaffMember($kit->staff)->handle($owner, $owner->assignment->member->id))
        ->toThrow(NotAllowed::class, 'A staff member cannot remove themselves.');
});

it('keeps the staff within the plan and refuses what cannot be a staff member', function (): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(1, Role::Owner, 'owner@corner.example');
    $add = new AddStaffMember($kit->staff, $kit->hasher);
    $add->handle($owner, new StaffInput('Bia', 'bia@corner.example', Role::Operator, 'correct horse'));

    expect(static fn (): StaffMemberId => $add->handle($owner, new StaffInput('Bia', 'BIA@corner.example', Role::Operator, 'correct horse')))
        ->toThrow(AlreadyOnStaff::class);

    $add->handle($owner, new StaffInput('Caio', 'caio@corner.example', Role::Operator, 'correct horse'));

    expect(static fn (): StaffMemberId => $add->handle($owner, new StaffInput('Dani', 'dani@corner.example', Role::Operator, 'correct horse')))
        ->toThrow(StaffLimitReached::class, 'The starter plan allows 3 staff members.');
});

it('names the refused field of a new staff member', function (string $name, string $email, string $password, StaffField $field): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(2, Role::Owner, 'owner@harbour.example');

    try {
        new AddStaffMember($kit->staff, $kit->hasher)->handle($owner, new StaffInput($name, $email, Role::Manager, $password));
    } catch (InvalidStaffData $error) {
        expect($error->field)->toBe($field);

        return;
    }

    throw new LogicException('The staff member was accepted.');
})->with([
    'blank name' => [' ', 'bia@harbour.example', 'correct horse', StaffField::Name],
    'bad email' => ['Bia', 'bia', 'correct horse', StaffField::Email],
    'short password' => ['Bia', 'bia@harbour.example', 'short', StaffField::Password],
]);

it('lets owners and managers configure the modules of their own company, within the plan', function (): void {
    $kit = new TenancyKit;
    $manager = $kit->actAs(1, Role::Manager, 'manager@corner.example');
    $operator = $kit->actAs(1, Role::Operator, 'operator@corner.example');
    $configure = new ConfigureModules($kit->companies);

    $configure->enable($manager, Module::CheckIn);

    expect($kit->companies->get($manager->company->id)->modules())->toBe([Module::CheckIn])
        ->and($kit->companies->get($kit->actAs(2, Role::Owner, 'owner@harbour.example')->company->id)->modules())->toBe([])
        ->and(static fn () => $configure->enable($manager, Module::Memberships))->toThrow(ModuleNotInPlan::class)
        ->and(static fn () => $configure->enable($operator, Module::Cashback))->toThrow(NotAllowed::class);

    $configure->disable($manager, Module::CheckIn);

    expect($kit->companies->get($manager->company->id)->modules())->toBe([]);
});

it('acts at each company with the role of the assignment there, and at no other', function (): void {
    $kit = new TenancyKit;
    $atCorner = $kit->actAs(1, Role::Operator, 'ana@both.example');
    $atHarbour = $kit->actAs(2, Role::Owner, 'ana@both.example');
    $add = new AddStaffMember($kit->staff, $kit->hasher);
    $input = new StaffInput('Bia', 'bia@both.example', Role::Operator, 'correct horse');

    expect($atCorner->assignment->member->id)->toEqual($atHarbour->assignment->member->id)
        ->and([$atCorner->company->name->value, $atHarbour->company->name->value])->toBe(['Corner Bar', 'Harbour Café'])
        ->and(static fn (): StaffMemberId => $add->handle($atCorner, $input))->toThrow(NotAllowed::class)
        ->and(static fn () => new ConfigureModules($kit->companies)->enable($atCorner, Module::CheckIn))->toThrow(NotAllowed::class)
        ->and($add->handle($atHarbour, $input))->toBeInstanceOf(StaffMemberId::class)
        ->and(static fn (): ActingStaff => new IdentifyStaff($kit->staff, $kit->companies)->handle($atHarbour->assignment->member->id, new CompanyId(3)))
        ->toThrow(StaffMemberNotFound::class);

    $operator = $kit->actAs(1, Role::Operator, 'operator@corner.example');

    expect(static fn (): ActingStaff => new IdentifyStaff($kit->staff, $kit->companies)->handle($operator->assignment->member->id, new CompanyId(2)))
        ->toThrow(StaffMemberNotFound::class);
});

it('lists the companies of a staff member by name, and none for a person on no staff', function (): void {
    $kit = new TenancyKit;
    $ana = $kit->actAs(2, Role::Manager, 'ana@both.example')->assignment->member->id;
    $kit->actAs(1, Role::Owner, 'ana@both.example');
    $list = new ListCompanies($kit->staff, $kit->companies);

    expect(array_map(static fn (Company $company): string => $company->name->value, $list->handle($ana)))->toBe(['Corner Bar', 'Harbour Café'])
        ->and($list->handle(new StaffMemberId(99)))->toBe([]);
});

it('assigns an existing account to a second company without touching its name or password', function (): void {
    $kit = new TenancyKit;
    $kit->actAs(1, Role::Operator, 'bia@corner.example');
    $owner = $kit->actAs(2, Role::Owner, 'owner@harbour.example');

    $id = new AddStaffMember($kit->staff, $kit->hasher)->handle($owner, new StaffInput('Someone Else', 'BIA@corner.example', Role::Manager, 'another password'));
    $signIn = new SignIn($kit->staff, $kit->hasher);

    expect(emails(new ListStaff($kit->staff)->handle($owner)))->toBe(['bia@corner.example', 'owner@harbour.example'])
        ->and($kit->staff->get(new CompanyId(2), $id)->role)->toBe(Role::Manager)
        ->and($kit->staff->get(new CompanyId(2), $id)->member->profile->name->value)->toBe('Operator bia@corner.example')
        ->and($kit->staff->get(new CompanyId(1), $id)->role)->toBe(Role::Operator)
        ->and($signIn->handle('bia@corner.example', 'correct horse'))->toEqual($id)
        ->and(static fn (): StaffMemberId => $signIn->handle('bia@corner.example', 'another password'))->toThrow(InvalidCredentials::class)
        ->and(static fn (): StaffMemberId => new AddStaffMember($kit->staff, $kit->hasher)->handle($owner, new StaffInput('Bia', 'bia@corner.example', Role::Operator, 'correct horse')))
        ->toThrow(AlreadyOnStaff::class);
});

it('counts the staff limit per company', function (): void {
    $kit = new TenancyKit;
    $corner = $kit->actAs(1, Role::Owner, 'owner@both.example');
    $harbour = $kit->actAs(2, Role::Owner, 'owner@both.example');
    $add = new AddStaffMember($kit->staff, $kit->hasher);

    foreach (['bia', 'caio'] as $name) {
        $add->handle($harbour, new StaffInput($name, "{$name}@harbour.example", Role::Operator, 'correct horse'));
        $add->handle($corner, new StaffInput($name, "{$name}@harbour.example", Role::Operator, 'unused'));
    }

    expect(static fn (): StaffMemberId => $add->handle($corner, new StaffInput('Dani', 'dani@harbour.example', Role::Operator, 'correct horse')))
        ->toThrow(StaffLimitReached::class)
        ->and($add->handle($harbour, new StaffInput('Dani', 'dani@harbour.example', Role::Operator, 'correct horse')))->toBeInstanceOf(StaffMemberId::class)
        ->and($kit->staff->forCompany(new CompanyId(2))->assignments)->toHaveCount(4);
});

it('removes the assignment only, and a person with none left cannot sign in', function (): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(1, Role::Owner, 'owner@corner.example');
    $kit->actAs(1, Role::Operator, 'bia@both.example');
    $bia = $kit->actAs(2, Role::Operator, 'bia@both.example')->assignment->member->id;
    $other = $kit->actAs(2, Role::Owner, 'owner@harbour.example');
    $signIn = new SignIn($kit->staff, $kit->hasher);

    new RemoveStaffMember($kit->staff)->handle($owner, $bia);

    expect($kit->staff->credentialsFor(EmailAddress::from('bia@both.example'))?->member->id)->toEqual($bia)
        ->and(array_map(static fn (Assignment $assignment): int => $assignment->company->value, $kit->staff->assignmentsOf($bia)))->toBe([2])
        ->and($signIn->handle('bia@both.example', 'correct horse'))->toEqual($bia);

    new RemoveStaffMember($kit->staff)->handle($other, $bia);

    expect($kit->staff->assignmentsOf($bia))->toBe([])
        ->and(static fn (): StaffMemberId => $signIn->handle('bia@both.example', 'correct horse'))->toThrow(InvalidCredentials::class)
        ->and($kit->hasher->spentChecks)->toBe(0);
});

it('never removes the last owner, even when two owners remove each other at once', function (): void {
    $kit = new TenancyKit;
    $ana = $kit->actAs(1, Role::Owner, 'ana@corner.example');
    $bia = $kit->actAs(1, Role::Owner, 'bia@corner.example');
    $remove = new RemoveStaffMember($kit->staff);

    // Both acting staff members were identified before either removal, as two requests at once are.
    $remove->handle($bia, $ana->assignment->member->id);

    expect(static fn () => $remove->handle($ana, $bia->assignment->member->id))->toThrow(NotAllowed::class, 'A company keeps at least one owner.')
        ->and(emails($kit->staff->forCompany(new CompanyId(1))->assignments))->toBe(['bia@corner.example']);
});

it('lets only owners change a role, at the acting company only', function (): void {
    $kit = new TenancyKit;
    $owner = $kit->actAs(1, Role::Owner, 'owner@corner.example');
    $manager = $kit->actAs(1, Role::Manager, 'manager@corner.example');
    $kit->actAs(1, Role::Operator, 'bia@both.example');
    $bia = $kit->actAs(2, Role::Operator, 'bia@both.example')->assignment->member->id;
    $other = $kit->actAs(2, Role::Owner, 'owner@harbour.example');
    $change = new ChangeStaffRole($kit->staff);

    $change->handle($owner, $bia, Role::Manager);

    expect(array_map(static fn (Assignment $assignment): array => [$assignment->company->value, $assignment->role], $kit->staff->assignmentsOf($bia)))
        ->toBe([[1, Role::Manager], [2, Role::Operator]])
        ->and(static fn () => $change->handle($manager, $bia, Role::Operator))->toThrow(NotAllowed::class, 'A staff member with the manager role cannot manage the staff.')
        ->and(static fn () => $change->handle($other, $manager->assignment->member->id, Role::Owner))->toThrow(StaffMemberNotFound::class)
        ->and($kit->staff->get(new CompanyId(1), $bia)->role)->toBe(Role::Manager)
        ->and($kit->staff->get(new CompanyId(1), $manager->assignment->member->id)->role)->toBe(Role::Manager);
});

it('never demotes the last owner, even when the owner demotes themselves', function (): void {
    $kit = new TenancyKit;
    $ana = $kit->actAs(1, Role::Owner, 'ana@corner.example');
    $bia = $kit->actAs(1, Role::Manager, 'bia@corner.example')->assignment->member->id;
    $change = new ChangeStaffRole($kit->staff);
    $anaId = $ana->assignment->member->id;

    expect(static fn () => $change->handle($ana, $anaId, Role::Manager))->toThrow(NotAllowed::class, 'A company keeps at least one owner.')
        ->and($kit->staff->get(new CompanyId(1), $anaId)->role)->toBe(Role::Owner);

    $change->handle($ana, $bia, Role::Owner);
    $change->handle($ana, $anaId, Role::Operator);

    expect($kit->staff->get(new CompanyId(1), $anaId)->role)->toBe(Role::Operator)
        ->and($kit->staff->get(new CompanyId(1), $bia)->role)->toBe(Role::Owner);
});

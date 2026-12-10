<?php

declare(strict_types=1);

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\AlreadyOnStaff;
use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\EmailAddress;
use App\Domain\Tenancy\EmailTaken;
use App\Domain\Tenancy\HashedPassword;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\NewStaffMember;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffProfile;
use App\Domain\Tenancy\StaffRepository;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\EloquentStaffRepository;
use App\Infrastructure\Persistence\NewAccountRows;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy\InMemoryStaffRepository;

uses(RefreshDatabase::class);

/*
 * The contract every StaffRepository keeps, given companies 1, 2 and 3. The in-memory adapter is the
 * reference; the Eloquent adapter runs it on MySQL.
 */
dataset('staff repositories', [
    'in memory' => fn (): StaffRepository => new InMemoryStaffRepository,
    'eloquent' => function (): StaffRepository {
        foreach ([1, 2, 3] as $id) {
            CompanyRecord::factory()->create(['id' => $id]);
        }

        return new EloquentStaffRepository(new NewAccountRows(app(ConnectionInterface::class)));
    },
]);

/**
 * Builds a new staff member of the company; the hash is a bcrypt one, as the user model keeps
 * hashes it is given and hashes anything else.
 *
 * @throws InvalidIdentifier when the company id is not positive.
 * @throws InvalidStaffData when the name or the email is refused.
 */
function newMember(int $company, string $name, string $email, Role $role = Role::Operator): NewStaffMember
{
    return new NewStaffMember(
        new CompanyId($company),
        StaffProfile::from($name, $email),
        $role,
        new HashedPassword('$2y$04$RssHrF.3CaTxz7GfOb4NO.R9sBgAtKFqxHhe.GGNe1qQ3SPyfe9zu'),
    );
}

/**
 * Lists the names of the members of the assignments.
 *
 * @param  list<Assignment>  $assignments  The assignments to read.
 * @return list<string>
 */
function names(array $assignments): array
{
    return array_map(static fn (Assignment $assignment): string => $assignment->member->profile->name->value, $assignments);
}

it('keeps each company\'s staff apart, by name', function (StaffRepository $staff): void {
    $bia = $staff->add(newMember(1, 'Bia', 'bia@a.example'));
    $ana = $staff->add(newMember(1, 'Ana', 'ana@a.example', Role::Owner));
    $staff->add(newMember(2, 'Caio', 'caio@b.example'));

    expect(names($staff->forCompany(new CompanyId(1))->assignments))->toBe(['Ana', 'Bia'])
        ->and(names($staff->forCompany(new CompanyId(3))->assignments))->toBe([])
        ->and($staff->get(new CompanyId(1), $ana)->role)->toBe(Role::Owner)
        ->and($staff->get(new CompanyId(1), $ana)->company)->toEqual(new CompanyId(1))
        ->and(static fn (): Assignment => $staff->get(new CompanyId(2), $bia))->toThrow(StaffMemberNotFound::class)
        ->and(static fn () => $staff->remove(new CompanyId(2), $bia))->toThrow(StaffMemberNotFound::class);
})->with('staff repositories');

it('assigns one account to several companies, each with its own role, once each', function (StaffRepository $staff): void {
    $ana = $staff->add(newMember(2, 'Ana', 'ana@a.example', Role::Owner));
    $staff->assign(new CompanyId(1), $ana, Role::Operator);

    expect(array_map(static fn (Assignment $assignment): array => [$assignment->company->value, $assignment->role], $staff->assignmentsOf($ana)))
        ->toBe([[1, Role::Operator], [2, Role::Owner]])
        ->and($staff->get(new CompanyId(1), $ana)->member)->toEqual($staff->get(new CompanyId(2), $ana)->member)
        ->and($staff->assignmentsOf(new StaffMemberId(99)))->toBe([])
        ->and(static fn () => $staff->assign(new CompanyId(1), $ana, Role::Manager))->toThrow(AlreadyOnStaff::class)
        ->and($staff->get(new CompanyId(1), $ana)->role)->toBe(Role::Operator);
})->with('staff repositories');

it('finds the credentials of an address, refuses a taken one, and removes an assignment only', function (StaffRepository $staff): void {
    $bia = $staff->add(newMember(1, 'Bia', 'bia@a.example'));
    $staff->assign(new CompanyId(2), $bia, Role::Manager);

    expect($staff->credentialsFor(EmailAddress::from('bia@a.example'))?->member->id)->toEqual($bia)
        ->and($staff->credentialsFor(EmailAddress::from('nobody@a.example')))->toBeNull()
        ->and(static fn (): StaffMemberId => $staff->add(newMember(3, 'Bia', 'bia@a.example')))->toThrow(EmailTaken::class)
        ->and($staff->forCompany(new CompanyId(3))->assignments)->toBe([]);

    $staff->remove(new CompanyId(1), $bia);

    expect($staff->forCompany(new CompanyId(1))->assignments)->toBe([])
        ->and(names($staff->forCompany(new CompanyId(2))->assignments))->toBe(['Bia'])
        ->and($staff->credentialsFor(EmailAddress::from('bia@a.example'))?->member->id)->toEqual($bia);

    $staff->remove(new CompanyId(2), $bia);

    expect($staff->assignmentsOf($bia))->toBe([])
        ->and($staff->credentialsFor(EmailAddress::from('bia@a.example'))?->member->id)->toEqual($bia);
})->with('staff repositories');

it('changes a role at one company only, and finds nobody off the staff', function (StaffRepository $staff): void {
    $ana = $staff->add(newMember(1, 'Ana', 'ana@a.example', Role::Owner));
    $staff->assign(new CompanyId(2), $ana, Role::Owner);
    $bia = $staff->add(newMember(2, 'Bia', 'bia@b.example'));

    $staff->changeRole(new CompanyId(1), $ana, Role::Manager);
    $staff->changeRole(new CompanyId(2), $bia, Role::Operator);

    expect(array_map(static fn (Assignment $assignment): array => [$assignment->company->value, $assignment->role], $staff->assignmentsOf($ana)))
        ->toBe([[1, Role::Manager], [2, Role::Owner]])
        ->and($staff->get(new CompanyId(2), $bia)->role)->toBe(Role::Operator)
        ->and(static fn () => $staff->changeRole(new CompanyId(1), $bia, Role::Owner))->toThrow(StaffMemberNotFound::class)
        ->and(static fn () => $staff->changeRole(new CompanyId(3), new StaffMemberId(99), Role::Owner))->toThrow(StaffMemberNotFound::class)
        ->and($staff->forCompany(new CompanyId(1))->assignments)->toHaveCount(1);
})->with('staff repositories');

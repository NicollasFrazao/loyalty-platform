<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The migration that moves each staff member's company and role from `users` into `company_staff`.
 * It runs the migrations on a database of its own (DatabaseMigrations), since it rolls that migration
 * back and forth, which a transaction around the test cannot hold. The rollback names the migration's
 * file, so the migrations added after it are left in place.
 */
uses(DatabaseMigrations::class);

/**
 * Reads the assignments, by staff member.
 *
 * @return list<array<mixed>>
 */
function assignmentRows(): array
{
    return array_values(DB::table('company_staff')->orderBy('user_id')->get(['company_id', 'user_id', 'role'])->map(
        static fn (object $row): array => (array) $row,
    )->all());
}

it('keeps every staff member\'s company and role, and puts them back on rollback', function (): void {
    $migration = ['--path' => 'database/migrations/2026_12_10_000000_create_company_staff_table.php'];

    expect(Artisan::call('migrate:rollback', $migration))->toBe(0)
        ->and(Schema::hasTable('company_staff'))->toBeFalse();

    $a = DB::table('companies')->insertGetId(['name' => 'Corner Bar', 'plan' => 'starter', 'status' => 'active']);
    $b = DB::table('companies')->insertGetId(['name' => 'Harbour Café', 'plan' => 'complete', 'status' => 'active']);
    $staffOf = static fn (int $company, string $role, string $name): int => DB::table('users')->insertGetId([
        'company_id' => $company, 'role' => $role, 'name' => ucfirst($name), 'email' => "{$name}@x.example", 'password' => 'hash',
    ]);
    $ana = $staffOf($a, 'owner', 'ana');
    $bia = $staffOf($a, 'operator', 'bia');
    $caio = $staffOf($b, 'manager', 'caio');

    expect(Artisan::call('migrate'))->toBe(0)
        ->and(assignmentRows())->toEqual([
            ['company_id' => $a, 'user_id' => $ana, 'role' => 'owner'],
            ['company_id' => $a, 'user_id' => $bia, 'role' => 'operator'],
            ['company_id' => $b, 'user_id' => $caio, 'role' => 'manager'],
        ])
        ->and(Schema::hasColumn('users', 'company_id'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'role'))->toBeFalse();

    DB::table('company_staff')->insert(['company_id' => $b, 'user_id' => $ana, 'role' => 'operator']);

    expect(Artisan::call('migrate:rollback', $migration))->toBe(0)
        ->and(DB::table('users')->orderBy('id')->get(['company_id', 'role'])->map(static fn (object $row): array => (array) $row)->all())
        ->toEqual([
            ['company_id' => $a, 'role' => 'owner'],
            ['company_id' => $a, 'role' => 'operator'],
            ['company_id' => $b, 'role' => 'manager'],
        ]);
});

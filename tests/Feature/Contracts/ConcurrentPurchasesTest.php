<?php

declare(strict_types=1);

use App\Application\Tenancy\IdentifyStaff;
use App\Application\Wallet\CreditCashback;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Wallet\LedgerEntry;
use App\Infrastructure\Persistence\Eloquent\CompanyCustomerRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyModuleRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyStaffRecord;
use App\Infrastructure\Persistence\Eloquent\CustomerRecord;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Wallet\WalletKit;

/*
 * The same purchase sent twice at once, each in its own transaction on its own MySQL connection, as
 * two requests would run. The data is committed, because the second connection cannot see what the
 * first has not committed; it is deleted after each test, the ledger first, since a ledger is never
 * deleted with its company.
 */
uses(DatabaseTruncation::class);

beforeEach(function (): void {
    config(['database.connections.other' => config('database.connections.'.DB::getDefaultConnection())]);
    DB::connection('other')->statement('SET SESSION innodb_lock_wait_timeout = 1');
});

afterEach(function (): void {
    DB::table('wallet_entries')->delete();
    DB::table('wallets')->delete();
    DB::table('companies')->delete();
    DB::table('customers')->delete();
    DB::table('users')->delete();
});

/**
 * Runs the callback in a transaction on the other connection, as a second request would, and rolls
 * the transaction back.
 *
 * @param  Closure(): mixed  $callback  What the second request does.
 */
function onOtherConnection(Closure $callback): mixed
{
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('other');
    DB::beginTransaction();

    try {
        return $callback();
    } finally {
        DB::rollBack();
        DB::setDefaultConnection($default);
    }
}

it('makes a purchase sent again wait for the first, and then answers with its entry', function (): void {
    $customer = new CustomerRecord;
    $customer->forceFill(['phone' => WalletKit::FOLLOWER, 'phone_verified_at' => now()])->save();
    $companies = [1 => CompanyRecord::factory()->create(['id' => 1]), 2 => CompanyRecord::factory()->create(['id' => 2])];
    $operator = User::factory()->memberOf($companies[1])->create();
    CompanyStaffRecord::query()->forceCreate(['company_id' => 2, 'user_id' => $operator->id, 'role' => Role::Operator->value]);

    foreach ($companies as $id => $company) {
        CompanyModuleRecord::query()->create(['company_id' => $id, 'module' => Module::Cashback->value]);
        CompanyCustomerRecord::query()->create(['company_id' => $id, 'customer_id' => $customer->id, 'followed_at' => now()]);
    }

    $purchase = WalletKit::purchase(WalletKit::FOLLOWER, 'NF-1', 10_000);
    $credit = static fn (int $company): LedgerEntry => app(CreditCashback::class)->handle(
        app(IdentifyStaff::class)->handle(new StaffMemberId($operator->id), new CompanyId($company)),
        $purchase,
    );

    DB::beginTransaction();
    $first = $credit(1);

    // While the first request is open, the second one waits for it at the same company (here until
    // the lock wait timeout), and does not wait at another company.
    expect(static fn (): mixed => onOtherConnection(static fn (): LedgerEntry => $credit(1)))
        ->toThrow(QueryException::class, 'Lock wait timeout');
    expect(onOtherConnection(static fn (): LedgerEntry => $credit(2)))->toBeInstanceOf(LedgerEntry::class);

    DB::commit();

    $replay = onOtherConnection(static fn (): LedgerEntry => $credit(1));

    expect($replay)->toBeInstanceOf(LedgerEntry::class)
        ->and($replay instanceof LedgerEntry ? $replay->id->value : null)->toBe($first->id->value)
        ->and(DB::table('wallet_entries')->where('company_id', 1)->count())->toBe(1)
        ->and(DB::table('standings')->where('company_id', 1)->value('spent_cents'))->toEqual(10_000);
});

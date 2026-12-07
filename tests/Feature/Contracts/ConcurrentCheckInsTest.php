<?php

declare(strict_types=1);

use App\Application\CheckIn\RecordCheckIn;
use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInTooSoon;
use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\Module;
use App\Infrastructure\Persistence\Eloquent\CompanyCustomerRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyModuleRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CustomerRecord;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;

/*
 * Two check-ins by the same customer at the same company, each in its own transaction on its own
 * MySQL connection, as two requests sent at once would run. The data is committed, because the
 * second connection cannot see what the first has not committed; it is deleted after each test so
 * the tests that roll back see an empty database.
 */
uses(DatabaseTruncation::class);

beforeEach(function (): void {
    config(['database.connections.second' => config('database.connections.'.DB::getDefaultConnection())]);
    DB::connection('second')->statement('SET SESSION innodb_lock_wait_timeout = 1');
});

afterEach(function (): void {
    // Deleting the companies and the customers cascades to everything this test stored.
    DB::table('companies')->delete();
    DB::table('customers')->delete();
});

/**
 * Runs the callback in a transaction on the second connection, as a second request would, and
 * rolls the transaction back.
 *
 * @param  Closure(): mixed  $callback  What the second request does.
 */
function onSecondConnection(Closure $callback): mixed
{
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('second');
    DB::beginTransaction();

    try {
        return $callback();
    } finally {
        DB::rollBack();
        DB::setDefaultConnection($default);
    }
}

it('makes a second check-in at the same company wait for the first, and then refuses it', function (): void {
    $customer = new CustomerRecord;
    $customer->forceFill(['phone' => '+5511912345678', 'phone_verified_at' => now()])->save();

    foreach ([1, 2] as $id) {
        CompanyRecord::factory()->create(['id' => $id]);
        CompanyModuleRecord::query()->create(['company_id' => $id, 'module' => Module::CheckIn->value]);
        CompanyCustomerRecord::query()->create(['company_id' => $id, 'customer_id' => $customer->id, 'followed_at' => now()]);
    }

    $first = new CompanyId(1);
    $second = new CompanyId(2);
    $me = new CustomerId($customer->id);

    DB::beginTransaction();
    app(RecordCheckIn::class)->handle($me, $first);

    // While the first request is open, the second one waits for it at the same company (here until
    // the lock wait timeout), and does not wait at another company.
    expect(static fn (): mixed => onSecondConnection(static fn (): mixed => app(RecordCheckIn::class)->handle($me, $first)))
        ->toThrow(QueryException::class, 'Lock wait timeout');
    expect(onSecondConnection(static fn (): mixed => app(RecordCheckIn::class)->handle($me, $second)))
        ->toBeInstanceOf(CheckIn::class);

    DB::commit();

    expect(static fn (): mixed => onSecondConnection(static fn (): mixed => app(RecordCheckIn::class)->handle($me, $first)))
        ->toThrow(CheckInTooSoon::class);
    expect(DB::table('check_ins')->where('company_id', $first->value)->count())->toBe(1)
        ->and(DB::table('standings')->where('company_id', $first->value)->value('check_ins'))->toEqual(1);
});

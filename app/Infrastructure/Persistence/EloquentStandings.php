<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\CheckIn\Standing;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\StandingRecord;
use UnexpectedValueException;

/**
 * Each customer's progress at each company, one row of `standings` per pair.
 */
final readonly class EloquentStandings implements Standings
{
    /**
     * Creates the pair's row when it is missing and locks it (`SELECT ... FOR UPDATE`) until the
     * transaction ends.
     *
     * The row is locked rather than the latest check-in because it exists for every pair once
     * created: a lock on a missing row is a gap lock, and gap locks do not block each other.
     * `INSERT IGNORE` waits on the unique key while another transaction creates the same row, and
     * turns a company that does not exist into a warning, which the gate then refuses.
     */
    public function hold(CustomerId $customer, CompanyId $company): void
    {
        StandingRecord::query()->insertOrIgnore([
            'customer_id' => $customer->value,
            'company_id' => $company->value,
            'check_ins' => 0,
            'spent_cents' => 0,
        ]);
        StandingRecord::query()
            ->where('customer_id', $customer->value)
            ->where('company_id', $company->value)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Returns the pair's row, or a fresh standing when there is none.
     *
     * @throws UnexpectedValueException when the row holds a negative amount.
     */
    public function of(CustomerId $customer, CompanyId $company): Standing
    {
        $record = StandingRecord::query()
            ->where('customer_id', $customer->value)
            ->where('company_id', $company->value)
            ->first();

        if ($record === null) {
            return Standing::fresh($customer, $company);
        }

        try {
            return new Standing($customer, $company, $record->check_ins, Money::fromCents($record->spent_cents));
        } catch (InvalidMoney $invalid) {
            throw new UnexpectedValueException("The standing {$record->id} holds a negative amount.", 0, $invalid);
        }
    }

    /**
     * Writes the pair's row, creating it the first time.
     *
     * An update by the unique key locks only the pair's row. An upsert (`INSERT ... ON DUPLICATE
     * KEY UPDATE`) is not used: on the duplicate it also locks the gap after the row, so a check-in
     * by the same customer at another company would wait for this transaction.
     */
    public function save(Standing $standing): void
    {
        $key = ['customer_id' => $standing->customer->value, 'company_id' => $standing->company->value];
        $progress = ['check_ins' => $standing->checkIns, 'spent_cents' => $standing->spent->cents];
        $row = StandingRecord::query()->where($key);

        if ($row->exists()) {
            $row->update($progress);

            return;
        }

        StandingRecord::query()->insert($key + $progress);
    }
}

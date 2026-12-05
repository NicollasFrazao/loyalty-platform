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
     * The pair's row, or a fresh standing when there is none.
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
     */
    public function save(Standing $standing): void
    {
        StandingRecord::query()->upsert(
            [[
                'customer_id' => $standing->customer->value,
                'company_id' => $standing->company->value,
                'check_ins' => $standing->checkIns,
                'spent_cents' => $standing->spent->cents,
            ]],
            ['customer_id', 'company_id'],
            ['check_ins', 'spent_cents'],
        );
    }
}

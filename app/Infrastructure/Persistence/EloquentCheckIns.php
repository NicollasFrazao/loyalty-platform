<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInNotFound;
use App\Domain\CheckIn\CheckIns;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\Visit;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CheckInRecord;
use Illuminate\Database\Eloquent\Builder;
use UnexpectedValueException;

/**
 * The check-ins, kept in `check_ins`; every query names the company whose check-ins it reads.
 */
final readonly class EloquentCheckIns implements CheckIns
{
    /**
     * Writes the check-in and returns it with the id the table gave it.
     *
     * @throws InvalidIdentifier when the table gives a key that is not positive, which it never does.
     */
    public function add(Visit $visit, CheckInStatus $status): CheckIn
    {
        $record = new CheckInRecord;
        $record->forceFill([
            'company_id' => $visit->company->value,
            'customer_id' => $visit->customer->value,
            'status' => $status->value,
            'latitude' => $visit->location?->latitude,
            'longitude' => $visit->location?->longitude,
            'checked_in_at' => $visit->at,
        ])->save();

        return new CheckIn(new CheckInId($record->id), $visit, $status);
    }

    /**
     * Finds the customer's newest check-in at the company that was not rejected.
     *
     * @throws UnexpectedValueException when the row holds a value no code writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public function latest(CustomerId $customer, CompanyId $company): ?CheckIn
    {
        $record = $this->of($company)
            ->where('customer_id', $customer->value)
            ->where('status', '!=', CheckInStatus::Rejected->value)
            ->orderByDesc('checked_in_at')
            ->orderByDesc('id')
            ->first();

        return $record === null ? null : CheckInRows::toCheckIn($record);
    }

    /**
     * Returns the company's check-in with the id.
     *
     * @throws CheckInNotFound when no check-in of the company has the id.
     * @throws UnexpectedValueException when the row holds a value no code writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public function get(CompanyId $company, CheckInId $id): CheckIn
    {
        return CheckInRows::toCheckIn($this->of($company)->find($id->value) ?? throw CheckInNotFound::withId($id));
    }

    /**
     * Lists the company's pending check-ins, oldest first.
     *
     * @return list<CheckIn>
     *
     * @throws UnexpectedValueException when a row holds a value no code writes.
     */
    public function pending(CompanyId $company): array
    {
        return array_values($this->of($company)
            ->where('status', CheckInStatus::Pending->value)
            ->orderBy('checked_in_at')
            ->orderBy('id')
            ->get()
            ->map(CheckInRows::toCheckIn(...))
            ->all());
    }

    /**
     * Writes the check-in's status; the visit itself never changes.
     */
    public function save(CheckIn $checkIn): void
    {
        $this->of($checkIn->visit->company)->whereKey($checkIn->id->value)->update(['status' => $checkIn->status->value]);
    }

    /**
     * The company's check-ins.
     *
     * @return Builder<CheckInRecord>
     */
    private function of(CompanyId $company): Builder
    {
        return CheckInRecord::query()->where('company_id', $company->value);
    }
}

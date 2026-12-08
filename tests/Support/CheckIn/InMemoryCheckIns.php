<?php

declare(strict_types=1);

namespace Tests\Support\CheckIn;

use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInNotFound;
use App\Domain\CheckIn\CheckIns;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\Visit;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;

/**
 * An in-memory store of check-ins, numbered from 1 in the order they were made.
 */
final class InMemoryCheckIns implements CheckIns
{
    /**
     * The check-ins, keyed by id.
     *
     * @var array<int, CheckIn>
     */
    private array $checkIns = [];

    /**
     * Numbers and keeps the check-in.
     *
     * @throws InvalidIdentifier when the next id is not positive, which it never is.
     */
    public function add(Visit $visit, CheckInStatus $status): CheckIn
    {
        $checkIn = new CheckIn(new CheckInId(count($this->checkIns) + 1), $visit, $status);
        $this->checkIns[$checkIn->id->value] = $checkIn;

        return $checkIn;
    }

    /**
     * Finds the newest check-in of the pair that was not rejected.
     */
    public function latest(CustomerId $customer, CompanyId $company): ?CheckIn
    {
        $latest = null;

        foreach ($this->checkIns as $checkIn) {
            if (
                $checkIn->visit->customer->value !== $customer->value
                || $checkIn->visit->company->value !== $company->value
                || $checkIn->status === CheckInStatus::Rejected
            ) {
                continue;
            }

            $latest = $checkIn;
        }

        return $latest;
    }

    /**
     * Returns the check-in, when it belongs to the company.
     *
     * @throws CheckInNotFound when no check-in of the company has the id.
     */
    public function get(CompanyId $company, CheckInId $id): CheckIn
    {
        $checkIn = $this->checkIns[$id->value] ?? null;

        if (
            $checkIn === null
            || $checkIn->visit->company->value !== $company->value
        ) {
            throw CheckInNotFound::withId($id);
        }

        return $checkIn;
    }

    /**
     * Lists the company's pending check-ins, oldest first.
     *
     * @return list<CheckIn>
     */
    public function pending(CompanyId $company): array
    {
        return array_values(array_filter(
            $this->checkIns,
            static fn (CheckIn $checkIn): bool => $checkIn->visit->company->value === $company->value
                && $checkIn->status === CheckInStatus::Pending,
        ));
    }

    /**
     * Replaces the check-in kept under its id.
     */
    public function save(CheckIn $checkIn): void
    {
        $this->checkIns[$checkIn->id->value] = $checkIn;
    }
}

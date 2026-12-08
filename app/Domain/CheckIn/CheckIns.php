<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;

/**
 * The check-ins of every company (port; implemented in Infrastructure).
 *
 * Every method that reads a company's check-ins takes the company: a check-in of another company is
 * not found.
 */
interface CheckIns
{
    /**
     * Records the visit with the status the rules gave it.
     */
    public function add(Visit $visit, CheckInStatus $status): CheckIn;

    /**
     * Finds the customer's latest check-in at the company that was not rejected: the one the
     * cooldown counts from.
     */
    public function latest(CustomerId $customer, CompanyId $company): ?CheckIn;

    /**
     * Returns one check-in of the company.
     *
     * @throws CheckInNotFound when no check-in of the company has the id.
     */
    public function get(CompanyId $company, CheckInId $id): CheckIn;

    /**
     * Lists the company's check-ins waiting for a staff member, oldest first.
     *
     * @return list<CheckIn>
     */
    public function pending(CompanyId $company): array;

    /**
     * Stores the staff member's answer to a check-in.
     */
    public function save(CheckIn $checkIn): void;
}

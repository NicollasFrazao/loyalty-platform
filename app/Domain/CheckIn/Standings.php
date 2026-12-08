<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;

/**
 * Each customer's progress at each company (port; implemented in Infrastructure).
 */
interface Standings
{
    /**
     * Holds the pair's standing until the surrounding transaction ends, so that a second check-in
     * by the same customer at the same company waits for the first and then sees it.
     *
     * Call it before anything else in the transaction: a read made earlier may answer from a
     * snapshot taken before the other transaction committed.
     */
    public function hold(CustomerId $customer, CompanyId $company): void;

    /**
     * Returns the customer's progress at the company; a fresh one when they have none yet.
     */
    public function of(CustomerId $customer, CompanyId $company): Standing;

    /**
     * Stores the progress.
     */
    public function save(Standing $standing): void;
}

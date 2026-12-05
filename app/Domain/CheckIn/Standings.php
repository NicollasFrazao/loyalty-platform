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
     * The customer's progress at the company; a fresh one when they have none yet.
     */
    public function of(CustomerId $customer, CompanyId $company): Standing;

    /**
     * Stores the progress.
     */
    public function save(Standing $standing): void;
}

<?php

declare(strict_types=1);

namespace Tests\Support\CheckIn;

use App\Domain\CheckIn\Standing;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;

/**
 * An in-memory store of each customer's standing at each company.
 */
final class InMemoryStandings implements Standings
{
    /**
     * The standings, keyed by "customer:company".
     *
     * @var array<string, Standing>
     */
    private array $standings = [];

    /**
     * Holds nothing: one process owns the memory, so check-ins already run one at a time.
     */
    public function hold(CustomerId $customer, CompanyId $company): void {}

    /**
     * Returns the pair's standing, or a fresh one.
     */
    public function of(CustomerId $customer, CompanyId $company): Standing
    {
        return $this->standings["{$customer->value}:{$company->value}"] ?? Standing::fresh($customer, $company);
    }

    /**
     * Keeps the standing under its pair.
     */
    public function save(Standing $standing): void
    {
        $this->standings["{$standing->customer->value}:{$standing->company->value}"] = $standing;
    }
}

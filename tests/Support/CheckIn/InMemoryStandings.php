<?php

declare(strict_types=1);

namespace Tests\Support\CheckIn;

use App\Domain\CheckIn\Standing;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;

/**
 * Keeps the standings in memory.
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
     * The pair's standing, or a fresh one.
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

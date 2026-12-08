<?php

declare(strict_types=1);

namespace Tests\Support\CheckIn;

use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Tenancy\CompanyId;

/**
 * An in-memory store of each company's rules and levels.
 */
final class InMemoryLoyaltyRules implements LoyaltyRules
{
    /**
     * The check-in rules, keyed by company id.
     *
     * @var array<int, CheckInRules>
     */
    private array $checkInRules = [];

    /**
     * The levels, keyed by company id.
     *
     * @var array<int, Levels>
     */
    private array $levels = [];

    /**
     * Returns the company's rules, or the defaults.
     *
     * @throws InvalidCheckInRules when the defaults are refused, which they never are.
     */
    public function checkInRulesOf(CompanyId $company): CheckInRules
    {
        return $this->checkInRules[$company->value] ?? new CheckInRules;
    }

    /**
     * Returns the company's levels, or none.
     *
     * @throws InvalidCheckInRules when the empty default is refused, which it never is.
     */
    public function levelsOf(CompanyId $company): Levels
    {
        return $this->levels[$company->value] ?? Levels::none();
    }

    /**
     * Keeps the rules.
     */
    public function saveCheckInRules(CompanyId $company, CheckInRules $rules): void
    {
        $this->checkInRules[$company->value] = $rules;
    }

    /**
     * Keeps the levels.
     */
    public function saveLevels(CompanyId $company, Levels $levels): void
    {
        $this->levels[$company->value] = $levels;
    }
}

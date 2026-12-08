<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Tenancy\CompanyId;

/**
 * The check-in rules and the levels each company set (port; implemented in Infrastructure).
 */
interface LoyaltyRules
{
    /**
     * Returns the company's check-in rules; the defaults when it has not set any.
     */
    public function checkInRulesOf(CompanyId $company): CheckInRules;

    /**
     * Returns the company's levels; none when it has not set any.
     */
    public function levelsOf(CompanyId $company): Levels;

    /**
     * Replaces the company's check-in rules.
     */
    public function saveCheckInRules(CompanyId $company, CheckInRules $rules): void;

    /**
     * Replaces the company's levels.
     */
    public function saveLevels(CompanyId $company, Levels $levels): void;
}

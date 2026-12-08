<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Application\Tenancy\ActingStaff;
use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Tenancy\NotAllowed;

/**
 * The use case that sets the check-in rules and the levels of the acting staff member's own
 * company; only owners and managers may.
 */
final readonly class ConfigureLoyaltyRules
{
    /**
     * Takes the rules.
     */
    public function __construct(private LoyaltyRules $rules) {}

    /**
     * Replaces the company's check-in rules; they apply to the next check-in.
     *
     * @throws NotAllowed when the role cannot configure the company.
     */
    public function setCheckInRules(ActingStaff $acting, CheckInRules $rules): void
    {
        $acting->ensureCanConfigure();
        $this->rules->saveCheckInRules($acting->company->id, $rules);
    }

    /**
     * Replaces the company's levels; every customer's level follows the new thresholds from then on.
     *
     * @throws NotAllowed when the role cannot configure the company.
     */
    public function setLevels(ActingStaff $acting, Levels $levels): void
    {
        $acting->ensureCanConfigure();
        $this->rules->saveLevels($acting->company->id, $levels);
    }
}

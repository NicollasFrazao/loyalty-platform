<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\LevelCalculator;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;

/**
 * Tells a customer their level at a company and the cashback it sets (use case).
 */
final readonly class ShowLevel
{
    /**
     * Takes the standings, the rules and the calculator.
     */
    public function __construct(
        private Standings $standings,
        private LoyaltyRules $rules,
        private LevelCalculator $calculator,
    ) {}

    /**
     * The customer's level at the company, computed from the thresholds the company has now.
     */
    public function handle(CustomerId $customer, CompanyId $company): LevelStatus
    {
        $standing = $this->standings->of($customer, $company);
        $levels = $this->rules->levelsOf($company);

        return new LevelStatus(
            $standing,
            $this->calculator->levelOf($levels, $standing),
            $this->calculator->cashbackOf($levels, $standing),
        );
    }
}

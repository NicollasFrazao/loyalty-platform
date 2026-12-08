<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\CheckIn\LevelCalculator;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\ModuleDisabled;

/**
 * The use case that tells a customer their level at a company and the cashback it sets, at the
 * companies where they may check in.
 */
final readonly class ShowLevel
{
    /**
     * Takes the gate, the standings, the rules and the calculator.
     */
    public function __construct(
        private CheckInGate $gate,
        private Standings $standings,
        private LoyaltyRules $rules,
        private LevelCalculator $calculator,
    ) {}

    /**
     * Computes the customer's level at the company from the thresholds the company has now.
     *
     * @throws CompanyNotFound when no company has the id.
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     * @throws CompanyNotFollowed when the customer does not follow the company.
     */
    public function handle(CustomerId $customer, CompanyId $company): LevelStatus
    {
        $this->gate->ensureOpen($customer, $company);
        $standing = $this->standings->of($customer, $company);
        $levels = $this->rules->levelsOf($company);

        return new LevelStatus(
            $standing,
            $levels->basis,
            $this->calculator->levelOf($levels, $standing),
            $this->calculator->cashbackOf($levels, $standing),
        );
    }
}

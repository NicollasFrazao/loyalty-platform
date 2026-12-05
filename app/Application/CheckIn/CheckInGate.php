<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\Following;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanyRepository;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleDisabled;

/**
 * Lets a customer reach a company's check-ins only when the company takes them and the customer
 * follows it, and hands over the company's rules.
 */
final readonly class CheckInGate
{
    /**
     * Takes the companies, the following and the rules.
     */
    public function __construct(
        private CompanyRepository $companies,
        private Following $following,
        private LoyaltyRules $rules,
    ) {}

    /**
     * The check-in rules of the company, once the customer may check in there.
     *
     * @throws CompanyNotFound when no company has the id.
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     * @throws CompanyNotFollowed when the customer does not follow the company.
     */
    public function rulesFor(CustomerId $customer, CompanyId $company): CheckInRules
    {
        $this->ensureOpen($customer, $company);

        return $this->rules->checkInRulesOf($company);
    }

    /**
     * Passes when the customer may reach the company's check-ins and levels.
     *
     * @throws CompanyNotFound when no company has the id.
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     * @throws CompanyNotFollowed when the customer does not follow the company.
     */
    public function ensureOpen(CustomerId $customer, CompanyId $company): void
    {
        $this->companies->get($company)->ensureServes(Module::CheckIn);

        $follows = array_any(
            $this->following->companiesOf($customer),
            static fn (CompanyId $followed): bool => $followed->value === $company->value,
        );

        if (! $follows) {
            throw CompanyNotFollowed::by($customer, $company);
        }
    }
}

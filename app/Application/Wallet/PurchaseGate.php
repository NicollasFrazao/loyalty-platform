<?php

declare(strict_types=1);

namespace App\Application\Wallet;

use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\CustomerNotFound;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Customer\Following;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleDisabled;

/**
 * The guard of a company's cashback, which lets a staff member record a purchase only while the
 * company credits cashback, and only for a customer who follows it.
 */
final readonly class PurchaseGate
{
    /**
     * Takes the customers and the following.
     */
    public function __construct(
        private CustomerRepository $customers,
        private Following $following,
    ) {}

    /**
     * Returns the customer who signs in with the phone, once the company may credit them cashback.
     *
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled cashback.
     * @throws CustomerNotFound when no customer signs in with the phone.
     * @throws CompanyNotFollowed when the customer does not follow the company.
     */
    public function customerOf(Company $company, PhoneNumber $phone): CustomerId
    {
        $company->ensureServes(Module::Cashback);
        $customer = $this->customers->findByPhone($phone) ?? throw CustomerNotFound::withPhone();

        if (! $this->following->follows($customer, $company->id)) {
            throw CompanyNotFollowed::by($customer, $company->id);
        }

        return $customer;
    }
}

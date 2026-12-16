<?php

declare(strict_types=1);

namespace Tests\Support\Wallet;

use App\Application\Tenancy\ActingStaff;
use App\Application\Wallet\CreditCashback;
use App\Application\Wallet\PurchaseGate;
use App\Application\Wallet\PurchaseInput;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\AlreadyOnStaff;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\EmailTaken;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleNotInPlan;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\PurchaseReference;
use Tests\Support\CheckIn\CheckInKit;

/**
 * The wallet's use case over in-memory ports, on top of {@see CheckInKit}: both companies credit
 * cashback, customer 1 (+5511912345678) follows both, and customer 2 (+5521987654321) follows none.
 */
final readonly class WalletKit
{
    /**
     * The phone customer 1 signs in with.
     */
    public const string FOLLOWER = '+5511912345678';

    /**
     * The phone customer 2 signs in with.
     */
    public const string STRANGER = '+5521987654321';

    /**
     * The kit of check-ins, standings and levels the purchases move.
     */
    public CheckInKit $checkIns;

    /**
     * The in-memory ledger the purchases are credited to.
     */
    public InMemoryWalletLedger $ledger;

    /**
     * Starts with the two customers, cashback on at both companies, and an empty ledger.
     *
     * @throws InvalidIdentifier when a fixed id is refused, which none is.
     * @throws CompanyNotFound when a fixed company is missing, which none is.
     * @throws ModuleNotInPlan when a plan lacks cashback, which none does.
     * @throws InvalidName when a fixed name is refused, which none is.
     * @throws InvalidCustomerData when a fixed phone is refused, which none is.
     */
    public function __construct()
    {
        $this->checkIns = new CheckInKit;
        $this->ledger = new InMemoryWalletLedger;
        $customers = $this->checkIns->customers;
        $companies = $customers->tenancy->companies;

        foreach ([self::FOLLOWER, self::STRANGER] as $phone) {
            $customers->customers->register(PhoneNumber::from($phone), $customers->clock->now());
        }

        foreach ([1, 2] as $company) {
            $companies->save($companies->get(new CompanyId($company))->enable(Module::Cashback));
        }
    }

    /**
     * Builds the use case that credits cashback.
     */
    public function creditCashback(): CreditCashback
    {
        $customers = $this->checkIns->customers;

        return new CreditCashback(
            new PurchaseGate($customers->customers, $customers->following),
            $this->ledger,
            $this->checkIns->progression(),
            $customers->clock,
        );
    }

    /**
     * Acts as an operator of the company, as it is stored now.
     *
     * @throws EmailTaken when an account appeared meanwhile, which it never does here.
     * @throws AlreadyOnStaff when the operator is already on the company's staff, which they never are.
     * @throws InvalidIdentifier when the company id is not positive.
     * @throws InvalidStaffData when the fixed email is refused, which it never is.
     * @throws CompanyNotFound when no company has the id.
     * @throws StaffMemberNotFound when the assignment just made is missing, which it never is.
     */
    public function operatorOf(int $company): ActingStaff
    {
        return $this->checkIns->customers->tenancy->actAs($company, Role::Operator, "operator@{$company}.example");
    }

    /**
     * Builds a purchase as the form sends it.
     *
     * @throws InvalidCustomerData when the phone is refused.
     * @throws InvalidPurchase when the reference is refused.
     * @throws InvalidMoney when the amount is negative.
     */
    public static function purchase(string $phone, string $reference, int $cents): PurchaseInput
    {
        return new PurchaseInput(PhoneNumber::from($phone), PurchaseReference::from($reference), Money::fromCents($cents));
    }

    /**
     * Returns the balance of the customer's wallet at the company, in cents.
     *
     * @throws InvalidIdentifier when an id is not positive.
     * @throws InvalidMoney when the wallet adds up to less than zero, which it never does here.
     */
    public function balance(int $customer, int $company): int
    {
        return $this->ledger->balanceOf(new CustomerId($customer), new CompanyId($company))->cents;
    }

    /**
     * Returns the cents the customer spent at the company, as their standing counts them.
     *
     * @throws InvalidIdentifier when an id is not positive.
     */
    public function spent(int $customer, int $company): int
    {
        return $this->checkIns->standings->of(new CustomerId($customer), new CompanyId($company))->spent->cents;
    }
}

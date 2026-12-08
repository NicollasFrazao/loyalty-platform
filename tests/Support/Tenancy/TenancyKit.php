<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Application\Tenancy\ActingStaff;
use App\Application\Tenancy\IdentifyStaff;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanyStatus;
use App\Domain\Tenancy\EmailTaken;
use App\Domain\Tenancy\HashedPassword;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\ModuleNotInPlan;
use App\Domain\Tenancy\NewStaffMember;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffProfile;
use App\Domain\Tenancy\Subscription;

/**
 * Two companies in memory, 1 (Corner Bar, Starter) and 2 (Harbour Café, Complete), and a way to
 * add staff to them and act as one.
 */
final readonly class TenancyKit
{
    /**
     * The in-memory store of the two companies.
     */
    public InMemoryCompanyRepository $companies;

    /**
     * The in-memory store of the companies' staff members.
     */
    public InMemoryStaffRepository $staff;

    /**
     * The test hasher every password goes through.
     */
    public PrefixHasher $hasher;

    /**
     * Starts with the two companies and no staff.
     *
     * @throws InvalidIdentifier when a fixed id is refused, which none is.
     * @throws InvalidName when a fixed name is refused, which none is.
     * @throws ModuleNotInPlan when a plan lacks a module, which none is given.
     */
    public function __construct()
    {
        $this->companies = new InMemoryCompanyRepository(
            new Company(new CompanyId(1), Name::from('Corner Bar'), new Subscription(Plan::Starter, CompanyStatus::Active)),
            new Company(new CompanyId(2), Name::from('Harbour Café'), new Subscription(Plan::Complete, CompanyStatus::Active)),
        );
        $this->staff = new InMemoryStaffRepository;
        $this->hasher = new PrefixHasher;
    }

    /**
     * Adds a staff member (password "correct horse") to the company and acts as them.
     *
     * @throws EmailTaken when someone already signs in with the email.
     * @throws InvalidIdentifier when the company id is not positive.
     * @throws InvalidStaffData when the email is refused.
     * @throws CompanyNotFound when no company has the id.
     * @throws StaffMemberNotFound when the member just added is missing, which it never is.
     */
    public function actAs(int $company, Role $role, string $email): ActingStaff
    {
        $id = $this->staff->add(new NewStaffMember(
            new CompanyId($company),
            StaffProfile::from(ucfirst($role->value).' '.$email, $email),
            $role,
            new HashedPassword('hashed:correct horse'),
        ));

        return new IdentifyStaff($this->staff, $this->companies)->handle($id);
    }
}

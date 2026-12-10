<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\Company;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanyRepository;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffRepository;

/**
 * The companies a staff member is assigned to (use case): where the back office lets them act.
 */
final readonly class ListCompanies
{
    /**
     * Takes the staff and the companies.
     */
    public function __construct(
        private StaffRepository $staff,
        private CompanyRepository $companies,
    ) {}

    /**
     * Lists the companies of the member's assignments, by name; none when they have no assignment.
     *
     * @return list<Company>
     *
     * @throws CompanyNotFound when a company of an assignment is gone, which deleting it prevents.
     */
    public function handle(StaffMemberId $member): array
    {
        $companies = array_map(
            fn (Assignment $assignment): Company => $this->companies->get($assignment->company),
            $this->staff->assignmentsOf($member),
        );
        usort($companies, static fn (Company $a, Company $b): int => strcmp($a->name->value, $b->name->value));

        return $companies;
    }
}

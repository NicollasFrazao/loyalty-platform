<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanyRepository;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Domain\Tenancy\StaffRepository;

/**
 * The use case that turns the staff member id the session keeps and the company a request names into
 * the acting staff member, when an assignment links them.
 */
final readonly class IdentifyStaff
{
    /**
     * Takes the staff and the companies.
     */
    public function __construct(
        private StaffRepository $staff,
        private CompanyRepository $companies,
    ) {}

    /**
     * Returns the member acting at the company, with the role of their assignment there.
     *
     * @throws StaffMemberNotFound when the member is not on the company's staff.
     * @throws CompanyNotFound when the company is gone.
     */
    public function handle(StaffMemberId $member, CompanyId $company): ActingStaff
    {
        $assignment = $this->staff->get($company, $member);

        return new ActingStaff($assignment, $this->companies->get($company));
    }
}

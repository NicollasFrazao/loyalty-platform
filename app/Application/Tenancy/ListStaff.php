<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\StaffRepository;

/**
 * The staff of the company the acting staff member acts at (use case).
 */
final readonly class ListStaff
{
    /**
     * Takes the staff.
     */
    public function __construct(private StaffRepository $staff) {}

    /**
     * Lists the company's assignments, by the member's name.
     *
     * @return list<Assignment>
     */
    public function handle(ActingStaff $acting): array
    {
        return $this->staff->forCompany($acting->company->id)->assignments;
    }
}

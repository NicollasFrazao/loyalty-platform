<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

/**
 * The state that says whether a company is open for business on the platform.
 */
enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}

<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when something that belongs to a module is asked of a company that has not
 * enabled it.
 */
final class ModuleDisabled extends DomainError
{
    /**
     * Builds the error for the module the company has not enabled.
     */
    public static function of(Module $module, CompanyId $company): self
    {
        return new self("Company {$company->value} has not enabled the {$module->value} module.");
    }
}

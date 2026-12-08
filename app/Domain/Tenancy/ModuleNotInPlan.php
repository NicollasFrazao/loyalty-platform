<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainError;

/**
 * The error raised when a company tries to enable a module its plan does not include.
 */
final class ModuleNotInPlan extends DomainError
{
    /**
     * Builds the error for the module the plan does not include.
     */
    public static function of(Module $module, Plan $plan): self
    {
        return new self("The {$plan->value} plan does not include the {$module->value} module.");
    }
}

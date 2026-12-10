<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Tenancy\ActingStaff;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * The provider that guards the acting staff member, the scope of every back-office use case: only
 * the `acting` middleware (`IdentifyActingStaff`) provides one, from the session and the company in
 * the route, once it has checked the assignment that links them.
 */
final class BackOfficeServiceProvider extends ServiceProvider
{
    /**
     * Binds the acting staff member to a refusal, which the `acting` middleware replaces for the
     * request it lets through: outside that group no company has been checked.
     */
    public function register(): void
    {
        $this->app->bind(ActingStaff::class, static function (): never {
            throw new LogicException('The acting staff member exists only on the routes behind the acting middleware.');
        });
    }
}

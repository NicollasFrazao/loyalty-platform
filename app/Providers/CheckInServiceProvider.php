<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\CheckIn\CheckIns;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\CheckIn\Standings;
use App\Infrastructure\Persistence\EloquentCheckIns;
use App\Infrastructure\Persistence\EloquentLoyaltyRules;
use App\Infrastructure\Persistence\EloquentStandings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\ServiceProvider;

/**
 * The composition root of check-ins and levels, which binds their storage so the use cases of
 * `App\Application\CheckIn` resolve from the container.
 */
final class CheckInServiceProvider extends ServiceProvider
{
    /**
     * Binds the check-ins, the standings and the companies' rules and levels.
     */
    public function register(): void
    {
        $this->app->bind(CheckIns::class, static fn (): CheckIns => new EloquentCheckIns);
        $this->app->bind(Standings::class, static fn (): Standings => new EloquentStandings);
        $this->app->bind(
            LoyaltyRules::class,
            static fn (Application $app): LoyaltyRules => new EloquentLoyaltyRules($app->make(ConnectionInterface::class)),
        );
    }
}

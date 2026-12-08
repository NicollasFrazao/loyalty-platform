<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Shared\DomainEvents;
use App\Infrastructure\Shared\LaravelDomainEvents;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * The composition root of the domain events, which travel through Laravel's dispatcher.
 */
final class DomainEventServiceProvider extends ServiceProvider
{
    /**
     * Binds the events.
     */
    public function register(): void
    {
        $this->app->bind(
            DomainEvents::class,
            static fn (Application $app): DomainEvents => new LaravelDomainEvents($app->make(Dispatcher::class)),
        );
    }
}

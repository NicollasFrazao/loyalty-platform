<?php

declare(strict_types=1);

namespace App\Infrastructure\Shared;

use App\Domain\Shared\DomainEvent;
use App\Domain\Shared\DomainEvents;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * The publisher of domain events through Laravel's event dispatcher, so a later phase reacts to one
 * with an ordinary listener of its class (queued when it implements `ShouldQueue`).
 */
final readonly class LaravelDomainEvents implements DomainEvents
{
    /**
     * Takes the dispatcher.
     */
    public function __construct(private Dispatcher $dispatcher) {}

    /**
     * Dispatches the event object itself.
     */
    public function publish(DomainEvent $event): void
    {
        $this->dispatcher->dispatch($event);
    }
}

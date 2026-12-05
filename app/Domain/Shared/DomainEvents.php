<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Tells the rest of the platform what happened in the domain (port; implemented in Infrastructure).
 */
interface DomainEvents
{
    /**
     * Hands the event to whoever listens for it.
     */
    public function publish(DomainEvent $event): void;
}

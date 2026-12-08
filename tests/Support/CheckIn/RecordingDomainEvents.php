<?php

declare(strict_types=1);

namespace Tests\Support\CheckIn;

use App\Domain\Shared\DomainEvent;
use App\Domain\Shared\DomainEvents;
use LogicException;

/**
 * A recorder of the events published, in order, for the test to read.
 */
final class RecordingDomainEvents implements DomainEvents
{
    /**
     * The events, in the order they were published.
     *
     * @var list<DomainEvent>
     */
    public private(set) array $published = [];

    /**
     * Keeps the event.
     */
    public function publish(DomainEvent $event): void
    {
        $this->published[] = $event;
    }

    /**
     * Lists the events of the class, in order.
     *
     * @template T of DomainEvent
     *
     * @param  class-string<T>  $class  The event class wanted.
     * @return list<T>
     */
    public function of(string $class): array
    {
        return array_values(array_filter($this->published, static fn (DomainEvent $event): bool => $event instanceof $class));
    }

    /**
     * Returns the first event of the class.
     *
     * @template T of DomainEvent
     *
     * @param  class-string<T>  $class  The event class wanted.
     * @return T
     *
     * @throws LogicException when no event of the class was published.
     */
    public function first(string $class): DomainEvent
    {
        return $this->of($class)[0] ?? throw new LogicException("No {$class} was published.");
    }
}

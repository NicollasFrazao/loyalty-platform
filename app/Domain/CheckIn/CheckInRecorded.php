<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainEvent;
use DateTimeImmutable;

/**
 * A check-in was confirmed and now counts towards the customer's level (domain event).
 */
final readonly class CheckInRecorded implements DomainEvent
{
    /**
     * Describes the event.
     *
     * @param  DateTimeImmutable  $at  When it was confirmed: the visit itself, or the staff member's answer.
     */
    public function __construct(
        public CheckIn $checkIn,
        public DateTimeImmutable $at,
    ) {}
}

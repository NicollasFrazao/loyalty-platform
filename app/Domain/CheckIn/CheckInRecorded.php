<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use App\Domain\Shared\DomainEvent;
use DateTimeImmutable;

/**
 * The domain event of a check-in that was confirmed and now counts towards the customer's level.
 */
final readonly class CheckInRecorded implements DomainEvent
{
    /**
     * Takes the confirmed check-in and the moment it was confirmed.
     *
     * @param  DateTimeImmutable  $at  When it was confirmed: the visit itself, or the staff member's answer.
     */
    public function __construct(
        public CheckIn $checkIn,
        public DateTimeImmutable $at,
    ) {}
}

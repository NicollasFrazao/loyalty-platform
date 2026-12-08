<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * A customer's recorded visit to a company; it counts towards their level once confirmed.
 */
final readonly class CheckIn
{
    /**
     * Takes the check-in's id, the visit it records and its status.
     */
    public function __construct(
        public CheckInId $id,
        public Visit $visit,
        public CheckInStatus $status,
    ) {}

    /**
     * Returns the same check-in, confirmed by a staff member.
     *
     * @throws CheckInAlreadyReviewed when it is not waiting for a staff member.
     */
    public function confirm(): self
    {
        return $this->review(CheckInStatus::Confirmed);
    }

    /**
     * Returns the same check-in, turned down by a staff member.
     *
     * @throws CheckInAlreadyReviewed when it is not waiting for a staff member.
     */
    public function reject(): self
    {
        return $this->review(CheckInStatus::Rejected);
    }

    /**
     * The same check-in with the staff member's answer.
     *
     * @throws CheckInAlreadyReviewed when it is not waiting for a staff member.
     */
    private function review(CheckInStatus $answer): self
    {
        if ($this->status !== CheckInStatus::Pending) {
            throw CheckInAlreadyReviewed::withId($this->id, $this->status);
        }

        return new self($this->id, $this->visit, $answer);
    }
}

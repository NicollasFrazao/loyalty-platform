<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInRecorded;
use App\Domain\CheckIn\LevelCalculator;
use App\Domain\CheckIn\LevelReached;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\CheckIn\Standing;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainEvents;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;

/**
 * The service that moves a customer's standing when something that counts happens, recalculates
 * their level, and publishes what happened: `CheckInRecorded`, then `LevelReached` when they
 * climbed.
 */
final readonly class LevelProgression
{
    /**
     * Takes the standings, the rules, the calculator and the events.
     */
    public function __construct(
        private Standings $standings,
        private LoyaltyRules $rules,
        private LevelCalculator $calculator,
        private DomainEvents $events,
    ) {}

    /**
     * Holds the customer's standing at the company until the surrounding transaction ends, so that
     * whatever counts there next runs one at a time ({@see Standings::hold()}).
     *
     * Call it first in the transaction.
     */
    public function hold(CustomerId $customer, CompanyId $company): void
    {
        $this->standings->hold($customer, $company);
    }

    /**
     * Returns the cashback the customer's level at the company sets now, before whatever is counted
     * next: none below every level.
     */
    public function cashbackOf(CustomerId $customer, CompanyId $company): CashbackRate
    {
        return $this->calculator->cashbackOf($this->rules->levelsOf($company), $this->standings->of($customer, $company));
    }

    /**
     * Counts a confirmed check-in.
     */
    public function countCheckIn(CheckIn $checkIn, DateTimeImmutable $at): void
    {
        $this->events->publish(new CheckInRecorded($checkIn, $at));
        $before = $this->standings->of($checkIn->visit->customer, $checkIn->visit->company);
        $this->advance($before, $before->afterCheckIn(), $at);
    }

    /**
     * Counts what a customer spent at a company, for companies whose levels are counted on spend
     * (the wallet calls it when a purchase is recorded).
     */
    public function countSpend(CustomerId $customer, CompanyId $company, Money $amount, DateTimeImmutable $at): void
    {
        $before = $this->standings->of($customer, $company);
        $this->advance($before, $before->afterSpending($amount), $at);
    }

    /**
     * Stores the new standing and publishes the level it reached, if it climbed.
     */
    private function advance(Standing $before, Standing $after, DateTimeImmutable $at): void
    {
        $this->standings->save($after);
        $climb = $this->calculator->climb($this->rules->levelsOf($after->company), $before, $after, $at);

        if (! $climb instanceof LevelReached) {
            return;
        }

        $this->events->publish($climb);
    }
}

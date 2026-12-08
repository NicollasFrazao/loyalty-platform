<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckIns;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\CheckInTooSoon;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\OutsideGeofence;
use App\Domain\CheckIn\Visit;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainError;
use App\Domain\Tenancy\CompanyId;

/**
 * The use case of a customer checking in at a company they follow, within the company's rules.
 */
final readonly class RecordCheckIn
{
    /**
     * Takes the gate, the check-ins, the progression and the clock.
     */
    public function __construct(
        private CheckInGate $gate,
        private CheckIns $checkIns,
        private LevelProgression $progression,
        private Clock $clock,
    ) {}

    /**
     * Records the check-in: confirmed and counted at once, or waiting for a staff member when the
     * company confirms its check-ins.
     *
     * Run it in a transaction: it holds the customer's standing at the company first, so two
     * check-ins sent at once are recorded one after the other, and the second one meets the
     * cooldown of the first.
     *
     * @param  Coordinates|null  $location  Where the phone was; null when the app sent no location.
     *
     * @throws DomainError when the customer may not check in at the company at all: unknown,
     *                     suspended or without check-ins, or not followed ({@see CheckInGate::rulesFor()}).
     * @throws CheckInTooSoon when the customer's latest check-in there is within the cooldown.
     * @throws OutsideGeofence when the company has a geofence and the phone was not inside it.
     */
    public function handle(CustomerId $customer, CompanyId $company, ?Coordinates $location = null): CheckIn
    {
        $this->progression->hold($customer, $company);
        $rules = $this->gate->rulesFor($customer, $company);
        $visit = new Visit($customer, $company, $this->clock->now(), $location);
        $status = $rules->admit($visit, $this->checkIns->latest($customer, $company));
        $checkIn = $this->checkIns->add($visit, $status);

        if ($status === CheckInStatus::Confirmed) {
            $this->progression->countCheckIn($checkIn, $visit->at);
        }

        return $checkIn;
    }
}

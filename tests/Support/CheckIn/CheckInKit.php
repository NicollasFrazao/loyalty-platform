<?php

declare(strict_types=1);

namespace Tests\Support\CheckIn;

use App\Application\CheckIn\CheckInGate;
use App\Application\CheckIn\ConfigureLoyaltyRules;
use App\Application\CheckIn\LevelProgression;
use App\Application\CheckIn\RecordCheckIn;
use App\Application\CheckIn\ReviewCheckIns;
use App\Application\CheckIn\ShowLevel;
use App\Domain\CheckIn\LevelCalculator;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidName;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleNotInPlan;
use Tests\Support\Customer\CustomerKit;

/**
 * The check-in use cases over in-memory ports, on the customers and companies of
 * {@see CustomerKit}: both companies take check-ins, and customer 1 follows both.
 */
final readonly class CheckInKit
{
    /**
     * The kit of customers, companies and the clock the check-ins run on.
     */
    public CustomerKit $customers;

    /**
     * The in-memory store the check-in use cases record into.
     */
    public InMemoryCheckIns $checkIns;

    /**
     * The in-memory progress of each customer at each company.
     */
    public InMemoryStandings $standings;

    /**
     * The rules and levels of each company.
     */
    public InMemoryLoyaltyRules $rules;

    /**
     * The recorder of the events the use cases publish.
     */
    public RecordingDomainEvents $events;

    /**
     * Starts with no check-in and the default rules.
     *
     * @throws InvalidIdentifier when a fixed id is refused, which none is.
     * @throws CompanyNotFound when a fixed company is missing from the tenancy kit, which none is.
     * @throws ModuleNotInPlan when a plan of the tenancy kit lacks the check-in module, which none does.
     * @throws InvalidName when a fixed name of the tenancy kit is refused, which none is.
     */
    public function __construct()
    {
        $this->customers = new CustomerKit;
        $this->checkIns = new InMemoryCheckIns;
        $this->standings = new InMemoryStandings;
        $this->rules = new InMemoryLoyaltyRules;
        $this->events = new RecordingDomainEvents;

        foreach ([1, 2] as $company) {
            $companies = $this->customers->tenancy->companies;
            $companies->save($companies->get(new CompanyId($company))->enable(Module::CheckIn));
            $this->customers->following->follow(new CustomerId(1), new CompanyId($company), $this->customers->clock->now());
        }
    }

    /**
     * Builds the use case that records check-ins.
     */
    public function recordCheckIn(): RecordCheckIn
    {
        return new RecordCheckIn(
            $this->gate(),
            $this->checkIns,
            $this->progression(),
            $this->customers->clock,
        );
    }

    /**
     * Builds the use case that answers pending check-ins.
     */
    public function reviewCheckIns(): ReviewCheckIns
    {
        return new ReviewCheckIns($this->checkIns, $this->progression(), $this->customers->clock);
    }

    /**
     * Builds the use case that sets rules and levels.
     */
    public function configure(): ConfigureLoyaltyRules
    {
        return new ConfigureLoyaltyRules($this->rules);
    }

    /**
     * Builds the use case that shows levels.
     */
    public function showLevel(): ShowLevel
    {
        return new ShowLevel($this->gate(), $this->standings, $this->rules, new LevelCalculator);
    }

    /**
     * Builds the gate that lets customers reach the companies' check-ins.
     */
    public function gate(): CheckInGate
    {
        return new CheckInGate($this->customers->tenancy->companies, $this->customers->following, $this->rules);
    }

    /**
     * Builds the service that moves standings.
     */
    public function progression(): LevelProgression
    {
        return new LevelProgression($this->standings, $this->rules, new LevelCalculator, $this->events);
    }
}

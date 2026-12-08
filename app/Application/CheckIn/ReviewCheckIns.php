<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Application\Tenancy\ActingStaff;
use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInAlreadyReviewed;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInNotFound;
use App\Domain\CheckIn\CheckIns;
use App\Domain\Shared\Clock;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\Module;
use App\Domain\Tenancy\ModuleDisabled;

/**
 * The use case in which the staff of a company that confirms its check-ins answer the ones waiting,
 * at the counter; every role may.
 */
final readonly class ReviewCheckIns
{
    /**
     * Takes the check-ins, the progression and the clock.
     */
    public function __construct(
        private CheckIns $checkIns,
        private LevelProgression $progression,
        private Clock $clock,
    ) {}

    /**
     * Lists the check-ins of the acting staff member's company waiting for an answer, oldest first.
     *
     * @return list<CheckIn>
     *
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     */
    public function pending(ActingStaff $acting): array
    {
        $acting->company->ensureServes(Module::CheckIn);

        return $this->checkIns->pending($acting->company->id);
    }

    /**
     * Confirms a check-in, which then counts towards the customer's level.
     *
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     * @throws CheckInNotFound when no check-in of the company has the id.
     * @throws CheckInAlreadyReviewed when the check-in is not waiting for an answer.
     */
    public function confirm(ActingStaff $acting, CheckInId $id): CheckIn
    {
        $confirmed = $this->waiting($acting, $id)->confirm();
        $this->checkIns->save($confirmed);
        $this->progression->countCheckIn($confirmed, $this->clock->now());

        return $confirmed;
    }

    /**
     * Turns a check-in down; it never counts.
     *
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     * @throws CheckInNotFound when no check-in of the company has the id.
     * @throws CheckInAlreadyReviewed when the check-in is not waiting for an answer.
     */
    public function reject(ActingStaff $acting, CheckInId $id): CheckIn
    {
        $rejected = $this->waiting($acting, $id)->reject();
        $this->checkIns->save($rejected);

        return $rejected;
    }

    /**
     * The check-in of the acting staff member's company.
     *
     * @throws CompanySuspended when the company is suspended.
     * @throws ModuleDisabled when the company has not enabled check-ins.
     * @throws CheckInNotFound when no check-in of the company has the id.
     */
    private function waiting(ActingStaff $acting, CheckInId $id): CheckIn
    {
        $acting->company->ensureServes(Module::CheckIn);

        return $this->checkIns->get($acting->company->id, $id);
    }
}

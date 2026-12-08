<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\CheckIn\CheckInRules;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Levels;
use App\Domain\CheckIn\LoyaltyRules;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CheckInRulesRecord;
use App\Infrastructure\Persistence\Eloquent\LevelBasisRecord;
use App\Infrastructure\Persistence\Eloquent\LevelRecord;
use Illuminate\Database\ConnectionInterface;
use UnexpectedValueException;

/**
 * Each company's check-in rules in `check_in_rules`, and its levels in `level_bases` and `levels`.
 */
final readonly class EloquentLoyaltyRules implements LoyaltyRules
{
    /**
     * Takes the connection whose transaction replaces the levels all at once.
     */
    public function __construct(private ConnectionInterface $connection) {}

    /**
     * Returns the company's rules, or the defaults when it has not set any.
     *
     * @throws UnexpectedValueException when the row holds a value no form writes.
     * @throws InvalidCheckInRules when the row holds a value out of its range, which no form writes.
     */
    public function checkInRulesOf(CompanyId $company): CheckInRules
    {
        $record = CheckInRulesRecord::query()->find($company->value);

        return $record === null ? new CheckInRules : CheckInRulesRows::toRules($record);
    }

    /**
     * Returns the company's levels, or none when it has not set any.
     *
     * @throws UnexpectedValueException when a row holds a value no form writes.
     * @throws InvalidCheckInRules when the rows hold levels that break the rules, which no form writes.
     */
    public function levelsOf(CompanyId $company): Levels
    {
        $basis = LevelBasisRecord::query()->find($company->value);

        if ($basis === null) {
            return Levels::none();
        }

        return LevelRows::toLevels(
            $company,
            $basis->basis,
            LevelRecord::query()->where('company_id', $company->value)->get(),
        );
    }

    /**
     * Writes the company's rules, creating the row the first time.
     */
    public function saveCheckInRules(CompanyId $company, CheckInRules $rules): void
    {
        CheckInRulesRecord::query()->updateOrCreate(['company_id' => $company->value], CheckInRulesRows::columns($rules));
    }

    /**
     * Replaces the company's basis and levels, in one transaction.
     */
    public function saveLevels(CompanyId $company, Levels $levels): void
    {
        $this->connection->transaction(static function () use ($company, $levels): void {
            LevelBasisRecord::query()->updateOrCreate(['company_id' => $company->value], ['basis' => $levels->basis->value]);
            LevelRecord::query()->where('company_id', $company->value)->delete();
            LevelRecord::query()->insert(LevelRows::rows($company, $levels));
        });
    }
}

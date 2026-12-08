<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\InvalidCheckInRules;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\Levels;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\LevelRecord;
use UnexpectedValueException;
use ValueError;

/**
 * The mapper between the rows of `level_bases` and `levels` and a company's levels, for {@see
 * EloquentLoyaltyRules}.
 */
final class LevelRows
{
    /**
     * Maps the rows to the levels they stand for, on the basis the company counts them.
     *
     * @param  string  $basis  The company's row of `level_bases`.
     * @param  iterable<LevelRecord>  $records  The company's rows of `levels`.
     *
     * @throws UnexpectedValueException when a row holds a value no form writes.
     */
    public static function toLevels(CompanyId $company, string $basis, iterable $records): Levels
    {
        try {
            $levels = [];

            foreach ($records as $record) {
                $levels[] = new Level(
                    Name::from($record->name),
                    $record->threshold,
                    CashbackRate::fromBasisPoints($record->cashback_basis_points),
                );
            }

            return new Levels(LevelBasis::from($basis), ...$levels);
        } catch (InvalidCheckInRules|InvalidName|ValueError $invalid) {
            throw new UnexpectedValueException("The levels of company {$company->value} hold a value no form writes.", 0, $invalid);
        }
    }

    /**
     * Maps the company's levels to their rows.
     *
     * @return list<array{company_id: int, name: string, threshold: int, cashback_basis_points: int}>
     */
    public static function rows(CompanyId $company, Levels $levels): array
    {
        return array_map(
            static fn (Level $level): array => [
                'company_id' => $company->value,
                'name' => $level->name->value,
                'threshold' => $level->threshold,
                'cashback_basis_points' => $level->cashback->basisPoints,
            ],
            $levels->all(),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\CheckIn\LevelStatus;
use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInTooSoon;
use App\Domain\CheckIn\Level;
use DateTimeInterface;

/**
 * The JSON of check-ins and levels in the customer API, as `docs/api/openapi.json` describes it.
 */
final class CheckInJson
{
    /**
     * A check-in.
     *
     * @return array{id: int, company_id: int, status: string, checked_in_at: string}
     */
    public static function checkIn(CheckIn $checkIn): array
    {
        return [
            'id' => $checkIn->id->value,
            'company_id' => $checkIn->visit->company->value,
            'status' => $checkIn->status->value,
            'checked_in_at' => $checkIn->visit->at->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * A check-in refused by the cooldown: why, and from when the next one is accepted.
     *
     * @return array{message: string, allowed_from: string}
     */
    public static function tooSoon(CheckInTooSoon $tooSoon): array
    {
        return [
            'message' => $tooSoon->getMessage(),
            'allowed_from' => $tooSoon->allowedFrom->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * A customer's level at a company, the progress it is computed from and the cashback it sets.
     *
     * @return array{company_id: int, basis: string, check_ins: int, spent_cents: int, level: array{name: string, threshold: int, cashback_basis_points: int}|null, cashback_basis_points: int}
     */
    public static function level(LevelStatus $status): array
    {
        $level = $status->level;

        return [
            'company_id' => $status->standing->company->value,
            'basis' => $status->basis->value,
            'check_ins' => $status->standing->checkIns,
            'spent_cents' => $status->standing->spent->cents,
            'level' => $level instanceof Level ? [
                'name' => $level->name->value,
                'threshold' => $level->threshold,
                'cashback_basis_points' => $level->cashback->basisPoints,
            ] : null,
            'cashback_basis_points' => $status->cashback->basisPoints,
        ];
    }
}

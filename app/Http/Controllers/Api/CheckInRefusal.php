<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\CheckIn\CheckInTooSoon;
use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\CheckIn\OutsideGeofence;
use App\Domain\Shared\DomainError;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\ModuleDisabled;
use App\Http\Problems\ProblemCode;
use App\Http\Problems\ProblemException;
use App\Http\Resources\CheckInJson;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The translation of the refusals of check-ins and levels into HTTP errors: a company that is not
 * there for customers is not found (404), one that does not take this customer's check-ins is
 * forbidden (403), a location outside the geofence is a refused value (422), and a check-in within
 * the cooldown is a conflict (409), a problem whose `allowed_from` says when the next one is
 * accepted.
 */
final class CheckInRefusal
{
    /**
     * Returns the error to throw for a domain error: its HTTP error, or the error itself when it
     * has none.
     */
    public static function toHttp(DomainError $error): Throwable
    {
        return match (true) {
            $error instanceof CompanyNotFound,
            $error instanceof CompanySuspended => new ProblemException(ProblemCode::NotFound, previous: $error),
            $error instanceof ModuleDisabled,
            $error instanceof CompanyNotFollowed => new ProblemException(ProblemCode::Forbidden, previous: $error),
            $error instanceof OutsideGeofence => ValidationException::withMessages(['location' => $error->getMessage()]),
            $error instanceof CheckInTooSoon => new ProblemException(ProblemCode::Conflict, CheckInJson::tooSoon($error), $error),
            default => $error,
        };
    }
}

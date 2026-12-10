<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Application\CheckIn\RecordCheckIn;
use App\Domain\CheckIn\CheckIn;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainError;
use App\Domain\Tenancy\CompanyId;
use App\Http\Problems\ProblemException;
use App\Http\Requests\Api\CheckInRequest;
use App\Http\Resources\CheckInJson;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * The endpoint where the signed-in customer checks in at a company they follow
 * (`/me/followed-companies/{company}/check-ins`).
 */
final readonly class CheckInController
{
    /**
     * Takes the use case, and the connection whose transaction keeps a check-in and the standing it
     * moved together, and holds the standing's row lock until both are written.
     */
    public function __construct(
        private RecordCheckIn $record,
        private ConnectionInterface $connection,
    ) {}

    /**
     * Checks the customer in: 201 with the check-in, confirmed or waiting for a staff member.
     *
     * @throws ValidationException when the location is malformed, missing or outside the geofence.
     * @throws ProblemException with 409 when the customer's latest check-in there is within the
     *                          cooldown, 404 when no active company has the id, or 403 when the
     *                          company does not take check-ins or the customer does not follow it.
     */
    public function store(CheckInRequest $request, CustomerId $customer, int $company): JsonResponse
    {
        try {
            $checkIn = $this->connection->transaction(
                fn (): CheckIn => $this->record->handle($customer, new CompanyId($company), $request->location()),
            );
        } catch (DomainError $refused) {
            throw CheckInRefusal::toHttp($refused);
        }

        return response()->json(CheckInJson::checkIn($checkIn), JsonResponse::HTTP_CREATED);
    }
}

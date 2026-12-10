<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Application\CheckIn\ShowLevel;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainError;
use App\Domain\Tenancy\CompanyId;
use App\Http\Problems\ProblemException;
use App\Http\Resources\CheckInJson;
use Illuminate\Http\JsonResponse;

/**
 * The signed-in customer's level at a company they follow (`/me/followed-companies/{company}/level`).
 */
final readonly class LevelController
{
    /**
     * Takes the use case.
     */
    public function __construct(private ShowLevel $show) {}

    /**
     * Shows the customer's level at the company, the progress it is computed from and the cashback
     * it sets.
     *
     * @throws ProblemException with 404 when no active company has the id, or 403 when the company does
     *                          not take check-ins or the customer does not follow it.
     */
    public function show(CustomerId $customer, int $company): JsonResponse
    {
        try {
            return response()->json(CheckInJson::level($this->show->handle($customer, new CompanyId($company))));
        } catch (DomainError $refused) {
            throw CheckInRefusal::toHttp($refused);
        }
    }
}

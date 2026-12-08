<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Application\Customer\DeleteAccount;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\CustomerNotFound;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Response;

/**
 * The endpoint that deletes the signed-in customer's own account (`DELETE /me`).
 */
final readonly class AccountController
{
    /**
     * Takes the use case.
     */
    public function __construct(private DeleteAccount $delete) {}

    /**
     * Deletes the account: the personal data is erased and every token revoked.
     *
     * @throws AuthenticationException when the account was deleted already.
     */
    public function destroy(CustomerId $customer): Response
    {
        try {
            $this->delete->handle($customer);
        } catch (CustomerNotFound) {
            throw new AuthenticationException;
        }

        return response()->noContent();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Application\Customer\ManageProfile;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\CustomerNotFound;
use App\Domain\Customer\InvalidCustomerData;
use App\Http\Problems\ProblemException;
use App\Http\Requests\Api\ProfileRequest;
use App\Http\Resources\CustomerJson;
use App\Http\Support\EntityTag;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * The signed-in customer's own account (`/me`): reading it and changing the profile, each answer
 * tagged with an `ETag` (ADR 0005).
 */
final readonly class ProfileController
{
    /**
     * Takes the profile use case.
     */
    public function __construct(private ManageProfile $profile) {}

    /**
     * Shows the customer, tagged with its `ETag`; `304` with no body when `If-None-Match` names the
     * tag.
     *
     * @throws AuthenticationException when the account was deleted.
     * @throws JsonException when the customer cannot be encoded.
     */
    public function show(Request $request, CustomerId $customer): JsonResponse
    {
        try {
            $response = $this->tagged(CustomerJson::customer($this->profile->show($customer)));
        } catch (CustomerNotFound) {
            throw new AuthenticationException;
        }

        $response->isNotModified($request);

        return $response;
    }

    /**
     * Merges a patch onto the profile, once `If-Match` names the current `ETag`.
     *
     * The check and the write are not atomic: the race is accepted, since only the customer edits
     * their own profile (ADR 0005).
     *
     * @throws ProblemException when `If-Match` is missing (428) or stale (412).
     * @throws ValidationException when a value is refused.
     * @throws AuthenticationException when the account was deleted.
     * @throws JsonException when the customer cannot be encoded.
     */
    public function update(ProfileRequest $request, CustomerId $customer): JsonResponse
    {
        try {
            EntityTag::of(CustomerJson::customer($this->profile->show($customer)))
                ->assertMatchedBy($request->headers->get('If-Match'));

            return $this->tagged(CustomerJson::customer($this->profile->update($customer, $request->toInput())));
        } catch (InvalidCustomerData $error) {
            throw ValidationException::withMessages([$error->field->value => $error->getMessage()]);
        } catch (CustomerNotFound) {
            throw new AuthenticationException;
        }
    }

    /**
     * The representation as JSON, with its `ETag`.
     *
     * @param  array<string, mixed>  $representation  The JSON the resource answers with.
     *
     * @throws JsonException when the representation cannot be encoded.
     */
    private function tagged(array $representation): JsonResponse
    {
        return response()->json($representation, headers: ['ETag' => EntityTag::of($representation)->value]);
    }
}

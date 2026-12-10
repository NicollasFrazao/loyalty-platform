<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Application\Customer\FollowCompanies;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\InvalidCursor;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\CompanySuspended;
use App\Http\Requests\Api\FollowedCompaniesRequest;
use App\Http\Resources\CustomerJson;
use App\Http\Support\OpaqueCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The companies the signed-in customer follows (`/me/followed-companies`).
 */
final readonly class FollowingController
{
    /**
     * Takes the use case.
     */
    public function __construct(private FollowCompanies $following) {}

    /**
     * Lists a page of the companies followed, in the order they were followed, with the cursor of
     * the next page in `next_cursor` and in a `Link` header; the last page has a null
     * `next_cursor`.
     *
     * @throws ValidationException when `limit` or `cursor` is refused.
     * @throws CompanyNotFound when a followed company is gone, which the foreign keys prevent.
     */
    public function index(FollowedCompaniesRequest $request, CustomerId $customer): JsonResponse
    {
        $limit = $request->limit();

        try {
            $page = $this->following->list($customer, $limit, $request->position());
        } catch (InvalidCursor $error) {
            throw FollowedCompaniesRequest::invalidCursor($error->getMessage());
        }

        $next = $page->next === null ? null : OpaqueCursor::encode($page->next);
        $headers = $next === null ? [] : [
            'Link' => sprintf('<%s?%s>; rel="next"', $request->url(), http_build_query(['cursor' => $next, 'limit' => $limit])),
        ];

        return response()->json([
            'data' => array_map(CustomerJson::company(...), $page->companies),
            'next_cursor' => $next,
        ], headers: $headers);
    }

    /**
     * Follows the company; following it again changes nothing.
     *
     * @throws NotFoundHttpException when no active company has the id.
     * @throws InvalidIdentifier when the company id in the path is not positive.
     */
    public function update(CustomerId $customer, int $company): Response
    {
        try {
            $this->following->follow($customer, new CompanyId($company));
        } catch (CompanyNotFound|CompanySuspended $missing) {
            throw new NotFoundHttpException($missing->getMessage(), $missing);
        }

        return response()->noContent();
    }

    /**
     * Stops following the company.
     *
     * @throws InvalidIdentifier when the company id in the path is not positive.
     */
    public function destroy(CustomerId $customer, int $company): Response
    {
        $this->following->unfollow($customer, new CompanyId($company));

        return response()->noContent();
    }
}

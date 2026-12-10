<?php

declare(strict_types=1);

namespace App\Http\Controllers\BackOffice;

use App\Application\Tenancy\ActingStaff;
use App\Application\Tenancy\RemoveStaffMember;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The endpoint that takes a staff member off the staff of the company in the URL; a person who is
 * not on it is not found.
 */
final readonly class StaffRemovalController
{
    /**
     * Takes the removal use case.
     */
    public function __construct(private RemoveStaffMember $remove) {}

    /**
     * Removes the staff member's assignment to the company.
     *
     * @throws AccessDeniedHttpException when the role cannot manage the staff, it is the acting one, or
     *                                   the company would be left without an owner.
     * @throws NotFoundHttpException when no member of the company has the id.
     * @throws InvalidIdentifier when the member id in the path is not positive.
     */
    public function destroy(ActingStaff $acting, int $member): RedirectResponse
    {
        try {
            $this->remove->handle($acting, new StaffMemberId($member));
        } catch (NotAllowed $refused) {
            throw new AccessDeniedHttpException($refused->getMessage(), $refused);
        } catch (StaffMemberNotFound $missing) {
            throw new NotFoundHttpException($missing->getMessage(), $missing);
        }

        return redirect()->route('back-office.staff', $acting->company->id->value, Response::HTTP_SEE_OTHER)->with('status', __('back-office.status.removed'));
    }
}

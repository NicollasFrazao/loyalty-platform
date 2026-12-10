<?php

declare(strict_types=1);

namespace App\Http\Controllers\BackOffice;

use App\Application\Tenancy\ActingStaff;
use App\Application\Tenancy\ChangeStaffRole;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use App\Http\Requests\BackOffice\StaffRoleRequest;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UnexpectedValueException;

/**
 * The endpoint that changes the role of a staff member of the company in the URL; a person who is
 * not on its staff is not found.
 */
final readonly class StaffRoleController
{
    /**
     * Takes the role-change use case.
     */
    public function __construct(private ChangeStaffRole $change) {}

    /**
     * Gives the staff member the role of the form at the company.
     *
     * @throws AccessDeniedHttpException when the role cannot manage the staff, or the company would
     *                                   be left without an owner.
     * @throws NotFoundHttpException when no member of the company has the id.
     * @throws InvalidIdentifier when the member id in the path is not positive.
     * @throws UnexpectedValueException when the validated role is missing.
     */
    public function update(StaffRoleRequest $request, ActingStaff $acting, int $member): RedirectResponse
    {
        try {
            $this->change->handle($acting, new StaffMemberId($member), $request->role());
        } catch (NotAllowed $refused) {
            throw new AccessDeniedHttpException($refused->getMessage(), $refused);
        } catch (StaffMemberNotFound $missing) {
            throw new NotFoundHttpException($missing->getMessage(), $missing);
        }

        return redirect()->route('back-office.staff', $acting->company->id->value, Response::HTTP_SEE_OTHER)->with('status', __('back-office.status.role_changed'));
    }
}

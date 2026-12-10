<?php

declare(strict_types=1);

namespace App\Http\Controllers\BackOffice;

use App\Application\Tenancy\ListCompanies;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\StaffMemberId;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The back office's home: the companies the signed-in staff member is assigned to, each a link to
 * its own pages.
 */
final readonly class CompanyController
{
    /**
     * Takes the use case that lists the companies.
     */
    public function __construct(private ListCompanies $companies) {}

    /**
     * Shows the companies, or sends the staff member straight to the only one (303).
     *
     * @throws AuthenticationException when no staff member is signed in.
     * @throws CompanyNotFound when a company of an assignment is gone, which deleting it prevents.
     * @throws InvalidIdentifier when the session holds an id that is not positive, which it never does.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $member = $request->user()?->getAuthIdentifier();

        if (! is_int($member)) {
            throw new AuthenticationException;
        }

        $companies = $this->companies->handle(new StaffMemberId($member));

        if (count($companies) === 1) {
            return redirect()->route('back-office.company', $companies[0]->id->value, Response::HTTP_SEE_OTHER);
        }

        return view('back-office.companies', ['companies' => $companies]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Tenancy\ActingStaff;
use App\Application\Tenancy\IdentifyStaff;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\CompanyNotFound;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffMemberNotFound;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The middleware that resolves the acting staff member from the session's member and the route's
 * `{company}`, for every route of the group under `/back-office/companies/{company}` (`acting`).
 *
 * A company the person is not assigned to answers 404, as one that does not exist does. The
 * controllers and middleware after it take `ActingStaff` injected, and the `company` parameter is
 * taken off the route, so no controller reads the company from the URL by itself.
 */
final readonly class IdentifyActingStaff
{
    /**
     * Takes the use case that checks the assignment, and the container the acting staff member is
     * bound in for the request.
     */
    public function __construct(
        private IdentifyStaff $identify,
        private Container $container,
    ) {}

    /**
     * Binds the acting staff member for the rest of the request, then passes it on.
     *
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     *
     * @throws NotFoundHttpException when the company does not exist or the member is not on its staff.
     * @throws InvalidIdentifier when the company in the path is not positive, which the route's pattern prevents.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user()?->getAuthIdentifier();

        if (! is_int($member)) {
            throw new LogicException('The acting middleware runs after the auth middleware.');
        }

        $route = $request->route();

        if (! $route instanceof Route) {
            throw new LogicException('The acting staff member is identified on a route only.');
        }

        $company = $route->parameter('company');

        if (! is_string($company)) {
            throw new LogicException('A route behind the acting middleware names a {company}.');
        }

        try {
            $acting = $this->identify->handle(new StaffMemberId($member), new CompanyId((int) $company));
        } catch (StaffMemberNotFound|CompanyNotFound $missing) {
            throw new NotFoundHttpException('No company of yours has this id.', $missing);
        }

        $route->forgetParameter('company');
        $this->container->instance(ActingStaff::class, $acting);

        try {
            return $next($request);
        } finally {
            // A long-lived worker keeps the container between requests; the next one starts without an
            // acting staff member.
            $this->container->forgetInstance(ActingStaff::class);
        }
    }
}

# 0006. The back office keeps Laravel's session routes, and its successful forms redirect with 303

- Status: accepted
- Date: 2026-12-06
- Issue: [#46](https://github.com/NicollasFrazao/loyalty-platform/issues/46), part of [#45](https://github.com/NicollasFrazao/loyalty-platform/issues/45)

## Context

The back office (L1, [ADR 0002](0002-tenancy.md)) is server-rendered HTML. The section "HTML routes"
of [api-conventions.md](../api-conventions.md) asks its routes to name resources, never actions, and
a successful form to redirect with `303 See Other` (post/redirect/get). Until now every form answered
Laravel's default `302`, and signing in and out are the routes `GET` and `POST /back-office/login` and
`POST /back-office/logout`: actions, by the guide's rule, which would call them a session resource.

Laravel's authentication is built on those names: the `auth` middleware sends a guest to the route
named `login`, and the `guest` middleware, the starter kits and every Laravel developer expect `login`
and `logout`.

## Decision

- **The session routes keep the paths and names Laravel gives them**: `GET` and
  `POST /back-office/login` (named `login`) and `POST /back-office/logout` (named `logout`). They are
  the one exception to "a URL names a resource" in the back office.
- **Every successful form `POST`, `PUT` or `DELETE` redirects with `303`**, so the browser follows it
  with a `GET` whatever the form's method: signing in (`redirect()->intended(..., 303)`), signing out,
  adding and removing a staff member, and switching a module. The controllers pass
  `Response::HTTP_SEE_OTHER`; a new form does the same.
- **A failed validation keeps Laravel's own redirect back, `302`**, with the errors and the old input
  in the session. The guide asks only that the form come back with its messages, and a `302` after a
  `POST` is followed with a `GET` by every browser.

### Exceptions that remain

The audit that closed [#45](https://github.com/NicollasFrazao/loyalty-platform/issues/45)
([#51](https://github.com/NicollasFrazao/loyalty-platform/issues/51), 2026-12-07) walked
`routes/web.php` against the guide's "HTML routes". The staff routes (`GET` and `POST /back-office/staff`,
`DELETE /back-office/staff/{member}`) and `PUT /back-office/modules/{module}` conform; besides the
session routes and the `302` above, one departure stays. Since [ADR 0007](0007-staff-in-several-companies.md)
(2026-12-10), these routes are under `/back-office/companies/{company}`, which adds a second row:

| Rule of the guide | What the back office does | Why |
| --- | --- | --- |
| Pages follow the resource naming (`index` of a collection at its own path) | `GET /back-office/companies/{company}` lists the company's modules, which `PUT /back-office/companies/{company}/modules/{module}` switches; there is no `GET .../modules` | The company's page is where a staff member lands once they pick a company (or straight after signing in, when they are on one staff only), and the modules are what it shows today. When the page gains more than the modules (L8, #9), the list moves to `GET /back-office/companies/{company}/modules` |
| The tenant comes from the credential, never from the URL | Every route that acts on a company is under `/back-office/companies/{company}`; `GET /back-office` lists the signed-in person's companies | A staff member can be on several companies' staff with one sign-in ([ADR 0007](0007-staff-in-several-companies.md)). The `acting` middleware checks the URL's company against the person's assignments and answers `404` for one they are not on, exactly like one that does not exist, as the guide asks. The customer API keeps the rule |

The `302` of a failed validation is listed in [tech-debt.md](../tech-debt.md) as TD-12, so it is
revisited with the rest of the back office in L8.

## Alternatives considered

- **A session resource** (`GET /back-office/session/create`, `POST /back-office/session`,
  `DELETE /back-office/session`). It follows the guide to the letter, but fights the framework's
  route names and redirects for no gain to the user, and the paths are not part of any client
  contract.
- **`303` on failed validation too.** It needs a custom exception renderer for the back office only,
  for the same browser behaviour.

## Consequences

- A test of a back-office form checks the status as well as the location (`assertStatus(303)` with
  `assertRedirect(...)`), as `tests/Feature/BackOffice/TenancyTest.php` does.
- A `PUT` or `DELETE` form is never replayed with its own method after the redirect.
- The two kinds of redirect coexist: `303` after success, `302` after a validation error.

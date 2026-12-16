---
type: doc
name: architecture
description: Layers and their dependency rules, where each kind of class goes, and the composition root
category: architecture
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Architecture

One Laravel 13 application on PHP 8.4 and MySQL 8.4. Laravel lives at the edges: HTTP, persistence,
queues, configuration. The rules of the problem (tenancy, levels, cashback, the wallet ledger,
vouchers, memberships) are plain PHP that can be read and tested without the framework. The decision
and its trade-offs are in [ADR 0001](adr/0001-layered-architecture.md).

## Layers

```
app/
  Domain/          entities, value objects, domain services,         depends on nothing outside Domain
                   repository interfaces, domain exceptions          (PHP's own classes allowed)
  Application/     use cases (command handlers), DTOs                Domain
  Infrastructure/  Eloquent models and repositories, queued jobs,    Domain, Application, Laravel,
                   adapters of external services                     database/ factories
  Http/            controllers, form requests, resources, views      Domain, Application, Laravel
  Console/         developer tooling (context:export, context:check) Laravel
  Providers/       composition root: binds ports to adapters         everything
```

### Layer rules

Checked by `composer check:architecture` (Deptrac, `deptrac.yaml`, run with `--fail-on-uncovered`):

| Rule | Why |
| --- | --- |
| `Domain` depends on nothing outside `Domain` | Levels, cashback and the ledger are tested in milliseconds, and cannot reach I/O or the framework by accident. |
| `Application` depends only on `Domain` | A use case talks to storage and to external services through interfaces declared in `Domain`; swapping an adapter touches `Infrastructure` and the provider only. |
| `Infrastructure` and `Http` never depend on each other | A controller reaches the database or a service only through a use case. |
| Only `Providers` sees every layer | Bindings live in one place, so the wiring is readable in one file. |
| Every third-party class belongs to the `Vendor` layer | A dependency on a namespace Deptrac does not know is reported as uncovered and fails the job: a new package has to be classified before it is used. |

### Where things go

| Kind of class | Folder |
| --- | --- |
| Entity, aggregate root | `app/Domain/<Context>/` |
| Value object (immutable, `final readonly`) | `app/Domain/<Context>/` |
| Domain service | `app/Domain/<Context>/` |
| Port: repository or external service interface | `app/Domain/<Context>/` |
| Domain exception | `app/Domain/<Context>/` |
| Use case and its input/output DTOs | `app/Application/<Context>/` |
| Repository implementation (Eloquent adapter of a port) | `app/Infrastructure/Persistence/` |
| Eloquent model, named `*Record` (the framework's `User` aside) | `app/Infrastructure/Persistence/Eloquent/` |
| Adapter of an external service (one-time codes, payments, push, mail), with its development double | `app/Infrastructure/<Service>/` |
| Controller, form request, resource | `app/Http/Controllers/`, `app/Http/Requests/`, `app/Http/Resources/` |
| HTTP middleware (request id, content negotiation, cache and rate-limit headers, module gate) | `app/Http/Middleware/`, registered in `bootstrap/app.php` or on the route |
| Problem details: the fixed codes and how an exception of the API becomes `application/problem+json` | `app/Http/Problems/`; `ProblemRenderer` is the one place errors under `api/*` are rendered, hooked in `bootstrap/app.php` |
| An HTTP-only encoding (an `ETag`, an opaque cursor) | `app/Http/Support/` |
| Binding of an interface to its implementation | `app/Providers/` |

`<Context>` is a folder per part of the domain, created when its first class arrives (planned:
`Tenancy`, `Customer`, `CheckIn`, `Wallet`, `Voucher`, `Membership`, `Notification`, and `Shared`
for identifiers, money and the `DomainError` base).

### Design rules inside the layers

- Constructor injection only; no service location (`app()`, facades) outside `Http`,
  `Infrastructure` and `Providers`.
- Composition over inheritance. Classes are `final` unless they are designed for extension; value
  objects are `final readonly`.
- Variation points are interfaces in `Domain` with one implementation each until a second one is
  needed.
- Domain errors are dedicated exception classes extending a `DomainError` base, named for what went
  wrong, created by named constructors.
- Money is an integer number of cents in a value object, never a float.

## What exists today

- `app/Domain/Shared/` — identifiers, `Name`, `Money` (cents), the `DomainError` base, the `Clock`
  port, and the `DomainEvent` marker with the `DomainEvents` port that publishes them.
- `app/Domain/Tenancy/` — L1 (#2): `Company` (a `Subscription` of a `Plan` and a `CompanyStatus`,
  and its `Module`s), `StaffMember` (the person) and their `Assignment` to each company with a
  `Role`, a company's `CompanyStaff` (the staff limit and the last owner, on a removal or a role change), the credentials
  (`EmailAddress`, `PlainPassword`, `HashedPassword`), the `CompanyRepository`, `StaffRepository` and
  `PasswordHasher` ports, and their errors ([ADR 0002](adr/0002-tenancy.md),
  [ADR 0007](adr/0007-staff-in-several-companies.md)).
- `app/Domain/Customer/` — L2 (#3): `Customer` with its `PhoneNumber` and `CustomerProfile`
  (`Document` is the CPF), the `CodePolicy` of one-time codes, the ports `CustomerRepository`,
  `CodeChallenges`, `OneTimeCodes`, `OtpSender` (which takes a `CodeDelivery`: the challenge's
  reference and the code's expiry, and raises `CodeDeliveryThrottled` or `CodeDeliveryUnavailable`),
  `Following` (which answers a `FollowedPage` at a time, after a `FollowingCursor`) and
  `AccessTokens`, and their errors ([ADR 0003](adr/0003-customers.md),
  [ADR 0009](adr/0009-sign-in-codes-through-message-gateway.md)).
- `app/Domain/CheckIn/` — L3 (#4): `Visit`, `CheckIn` and its `CheckInStatus`; a company's
  `CheckInRules` (cooldown, `Confirmation`, and a `LocationPolicy`: `AnyLocation` or `Geofence` with
  `Coordinates`); `Level`, `Levels` on a `LevelBasis`, `CashbackRate`; a customer's `Standing` and the
  `LevelCalculator` domain service; the events `CheckInRecorded` and `LevelReached`; the ports
  `CheckIns`, `Standings` and `LoyaltyRules`, and their errors
  ([ADR 0004](adr/0004-check-in-and-levels.md)). `CashbackRate::applyTo()` turns a rate into the
  cashback of an amount, rounded down.
- `app/Domain/Wallet/` — L4 (#5): `Purchase` and its `PurchaseReference`, `NewLedgerEntry` and
  `LedgerEntry` (with a `WalletEntryId` and an `EntryKind`), the `WalletLedger` port (`hold`,
  `balanceOf`, `creditFor`, `append`), and the errors `InvalidPurchase` and
  `PurchaseReferenceReused` ([ADR 0008](adr/0008-wallet-ledger.md)).
- `app/Application/Tenancy/` — `ActingStaff` (an assignment and its company, the scope of every
  back-office use case), `IdentifyStaff` (the session's member at a company), `ListCompanies`,
  `SignIn`, `ConfigureModules`, `ListStaff`, `AddStaffMember`, `ChangeStaffRole`,
  `RemoveStaffMember`.
- `app/Application/Customer/` — `RequestCode`, `VerifyCode`, `CustomerSession`, `ManageProfile`,
  `FollowCompanies` (a page of `FollowedCompanies`), `DeleteAccount`.
- `app/Application/CheckIn/` — `RecordCheckIn` (through the `CheckInGate`), `ReviewCheckIns`,
  `ConfigureLoyaltyRules`, `ShowLevel` (a `LevelStatus`), and `LevelProgression`, which moves a
  standing, recalculates the level and publishes the events, and tells the cashback of the level a
  customer has now (`cashbackOf`).
- `app/Application/Wallet/` — `CreditCashback` (a `PurchaseInput`, through the `PurchaseGate`):
  holds the wallet and then the standing, credits the cashback of the level before the purchase once
  per purchase reference, and counts the purchase as spend.
- `app/Infrastructure/` — `Persistence/EloquentCompanyRepository` and `EloquentStaffRepository`
  (with `CompanyRows`; `StaffRows` and `NewAccountRows` for the accounts in `users`, `AssignmentRows`
  for `company_staff`), `Tenancy/FrameworkPasswordHasher`;
  `Persistence/EloquentCustomerRepository` (with `CustomerRows`), `EloquentCodeChallenges` and
  `EloquentFollowing`; `Persistence/EloquentCheckIns`, `EloquentStandings` and
  `EloquentLoyaltyRules` (with `CheckInRows`, `CheckInRulesRows` and `LevelRows`);
  `Persistence/EloquentWalletLedger` (with `LedgerEntryRows`; `wallets` is the lock and
  `wallet_entries` the append-only ledger, whose `WalletEntryRecord` refuses updates and deletes); `Customer/HmacOneTimeCodes`, the two `OtpSender`s chosen by `OTP_SENDER`:
  `LogOtpSender` (the development double, the default) and `GatewayOtpSender` (an SMS through
  message-gateway's `POST /v1/messages`, with `GatewaySettings` and `GatewayAnswers`, which maps its
  answers onto the use case's errors; [ADR 0009](adr/0009-sign-in-codes-through-message-gateway.md)),
  and `SanctumAccessTokens`; `Shared/SystemClock` and `Shared/LaravelDomainEvents` (domain events through
  Laravel's dispatcher).
- `app/Http/` — the back office (`Controllers/BackOffice/`: sign-in, the list of companies, modules,
  staff, and the purchases that credit cashback, whose refusals `PurchaseRefusal` turns into a 403
  or a form error), the `acting` middleware (`Middleware/IdentifyActingStaff`, which checks the URL's company
  against the signed-in person's assignments and provides the `ActingStaff`) and the `module:<name>`
  middleware (`Middleware/EnsureModuleEnabled`); the customer API
  (`Controllers/Api/`, `Requests/Api/`, `Resources/CustomerJson` and `Resources/CheckInJson`; the
  check-in and level routes turn the gate's refusals into 404 and 403 through `CheckInRefusal`;
  every request of the API extends `Requests/Api/ApiRequest`, which refuses with `422` any body field
  or query parameter its rules do not name, and `Middleware/RefuseUnreadInput` applies the empty
  `NoInputRequest` to the routes whose action takes none), described in
  [`docs/api/openapi.json`](/docs/api/openapi.json). The API's foundation
  ([ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md)): `Problems/` renders every error
  under `api/*` as problem details (`Problem`, its fixed `ProblemCode`s, `ProblemResponse`, and
  `ProblemRenderer`, registered in `bootstrap/app.php`); `Middleware/AssignRequestId` (global, first)
  gives every response an `X-Request-Id` and the logs its `request_id`; `NegotiateJson` (the `api`
  group) answers 406 and 415, and 400 to a body that is not valid JSON, and a route names the body types it reads as its parameter
  (`PATCH /me` reads `application/merge-patch+json`); `Support/EntityTag` hashes a representation
  into a strong `ETag`, which `GET /me` answers `304` to and `PATCH /me` requires as `If-Match`
  (428 without it, 412 when stale); `Support/OpaqueCursor` turns a collection's position into the
  base64url cursor that `GET /me/followed-companies` answers in `next_cursor` and in `Link: rel="next"`;
  `PrivateNoStore` marks the signed-in routes `Cache-Control: private, no-store`; and `RateLimitHeaders` turns the throttle's headers into
  `RateLimit` and `RateLimit-Policy` for the named limiters `auth` and `customer`, which
  `AppServiceProvider` defines. `bootstrap/app.php` puts the three route middleware in Laravel's
  priority list, so negotiation runs before authentication, the headers wrap the throttle, and
  `RefuseUnreadInput` runs after the throttle, where a form request would.
- `app/Console/` — `ContextSurfaces` and the two `context:*` commands (see [tooling.md](tooling.md)).
- `app/Infrastructure/Persistence/Eloquent/User.php` — the framework's user model, moved out of
  `app/Models` so Eloquent stays in Infrastructure.
- `app/Providers/` — `TenancyServiceProvider` binds the tenancy ports; `BackOfficeServiceProvider`
  refuses the `ActingStaff` outside the `acting` group; `CustomerServiceProvider` binds the customers' storage
  and the clock, `OneTimeCodeServiceProvider` the codes and their sender, and
  `CustomerApiServiceProvider` the tokens and the `CustomerId` of the request's token;
  `DomainEventServiceProvider` binds the domain events to Laravel's dispatcher,
  `CheckInServiceProvider` the storage of check-ins, standings and loyalty rules, and
  `WalletServiceProvider` the wallet's ledger.
- `routes/web.php` — the welcome page and the back office (`/back-office` lists the person's
  companies; every route that acts on one is under `/back-office/companies/{company}`, behind
  `acting`; the purchases, `/back-office/companies/{company}/purchases`, also behind
  `module:cashback`);
  `/up` is Laravel's health route, used by the container's health check.
- `routes/api.php` — the customer API under `/api/v1` (no route names a customer): `auth/codes`,
  `auth/tokens` (`auth/tokens/current` to sign out), `me`, `me/followed-companies`, and a company's
  `check-ins` and `level` under it, throttled by the `auth` and `customer` limiters. A request to
  the API passes, in this order, `AssignRequestId` (global), `NegotiateJson`, `PrivateNoStore` (the
  signed-in routes), Sanctum's authentication, `RateLimitHeaders`, the throttle and
  `RefuseUnreadInput`; any exception on
  the way out is rendered by `ProblemRenderer`.

## Runtime

- `docker compose up`:
  - `app`: FrankenPHP, Caddy and PHP 8.4 in one process, serving `public/` on port 8000;
  - `queue`: the queue worker;
  - `mysql`: MySQL 8.4;
  - `mailpit`: catches every e-mail, at http://localhost:8025.
- The app's entrypoint installs the Composer dependencies on a fresh clone, creates `.env`, generates
  the key and runs the migrations and the seeders.
- The MySQL connection reads at `READ COMMITTED` (`config/database.php`), so a read made after a
  row lock sees what committed before it ([ADR 0008](adr/0008-wallet-ledger.md)).
- Sessions, cache and queue use the database drivers (Laravel's defaults). The tests use the
  `loyalty_testing` database on the same MySQL, and array drivers (`phpunit.xml`).

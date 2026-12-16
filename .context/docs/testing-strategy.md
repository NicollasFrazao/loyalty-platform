---
type: doc
name: testing-strategy
description: Unit and feature tests with Pest, the coverage gate, and what each phase must test
category: testing
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Testing strategy

Tests are written with [Pest](https://pestphp.com) 4 on PHPUnit 12. `composer test:coverage` (the
`test` CI job) runs them all with pcov and fails under **80% line coverage of `app/`**.

## Layers

| Suite | Folder | Boots Laravel | For |
| --- | --- | --- | --- |
| Unit | `tests/Unit/` | **no** | Domain and application classes, and any class that takes its collaborators by constructor |
| Feature | `tests/Feature/` | yes (`Tests\TestCase`) | Routes, Artisan commands, repositories, the wiring of the provider |

`tests/Pest.php` binds `Tests\TestCase` to `Feature` only. Keep it that way: a domain test that
needs the container is a sign the class reaches outside the domain.

## Database

Feature tests run on **MySQL 8.4**, the image of `docker-compose.yml`, because the queries and the
constraints that repeat the domain rules are MySQL's.
`phpunit.xml` sets `DB_CONNECTION=mysql` and `DB_DATABASE=loyalty_testing`, a database of its own, so a
test run never wipes the app's data; the host and the credentials come from `.env` (the compose
service). MySQL creates `loyalty_testing` when its volume is new (`docker/mysql/initdb/`). In CI the `test` job runs the same image as a
service and points `DB_HOST` at it. Tests that touch the database use `RefreshDatabase`.

Cache, session and mail use array drivers. The other variables of `phpunit.xml` win over `.env`:
Laravel's environment loader never overwrites a variable that is already set. `phpunit.xml` also
sets a test-only `APP_KEY`, so the tests need no generated key; CI copies `.env.example` to `.env`
before running them, as a developer's checkout has one.

Unit tests never touch the database, so `tests/Unit/` runs without the stack.

## Conventions

- **Files mirror the code**: the test of `app/<path>/<Class>.php` is
  `tests/Unit/<path>/<Class>Test.php` (`tests/Unit/Domain/CheckIn/`, `tests/Unit/Application/Customer/`),
  or the same path under `tests/Feature/` when it boots Laravel
  (`tests/Feature/Infrastructure/LaravelDomainEventsTest.php`). A port's contract and a route's HTTP
  test are the exceptions, named for the port (`tests/Feature/Contracts/`) and the surface
  (`tests/Feature/Api/`, `tests/Feature/BackOffice/`).
- One behaviour per test, named as a sentence about the behaviour, not the method: `it('reports a
  surface edited by hand and a missing one')`.
- **Arrange, act, assert**: three blocks separated by a blank line when the test is longer than three
  lines, one act per test, and one reason to fail.
- No `$this->property` state in Pest closures: PHPStan cannot type it. Use a typed helper instead
  (`tests/Support/ScratchRepository.php` is the model) and the namespaced Laravel functions
  (`Pest\Laravel\get`, the `command()` helper in `tests/Pest.php`).
- Files the test writes go under the system temp directory, through a helper that deletes them after
  each test (`ScratchRepository::deleteAll()` in `tests/Pest.php`).
- **Fakes over mocks.** A port's in-memory adapter is a class in `tests/Support/<Area>/`
  (`InMemoryCompanyRepository`, `InMemoryCustomerRepository`, `InMemoryCheckIns`), reused by every
  test of that port. A recording fake stands in for an interaction the test is about
  (`RecordingOtpSender` keeps the codes sent, `RecordingDomainEvents` the events published); a mock
  is for an interaction only, never for supplying data.
- A port (repository interface) is tested by a **contract**: one test file per port in
  `tests/Feature/Contracts/`, its tests run `->with()` a dataset of adapters. The in-memory adapter in
  `tests/Support/<Area>/` is the reference; the Eloquent adapter joins the dataset and runs on
  MySQL. What only one adapter does (its storage format, refusing a row it did not write, a save that
  is all or nothing) is tested next to it, in `tests/Feature/Infrastructure/Persistence/`.
- **A catalogue of builders.** Test data comes from the kits of `tests/Support/` and the model
  factories of `database/factories/`, each with valid defaults, so a test states only what it is
  about: `TenancyKit` (two companies, `actAs()` a person at one of them, assigning an existing
  account again for a second company), `CustomerKit` (the customer
  use cases on in-memory adapters, `signUp()` a customer), `CheckInKit` (on top of `CustomerKit`, the
  check-in use cases and the loyalty rules), `WalletKit` (on top of `CheckInKit`, the wallet's use
  case on `InMemoryWalletLedger`, cashback on at both companies, a customer who follows them and one
  who does not, `operatorOf()` a company) and `CompanyFactory` / `UserFactory` (`memberOf()` puts
  the account on a company's staff) for feature tests.
- **Time is injected.** The domain and the use cases read the time through the `Clock` port
  (`app/Domain/Shared/Clock.php`), never from the system; `SystemClock` is the only adapter that does.
  Tests use `FixedClock` (`tests/Support/Customer/FixedClock.php`) and move it with `advance()`; they
  never sleep.
- **Limits that keep the suite fast and deterministic**: a unit test has no network, no database and
  no disk outside the temp directory `ScratchRepository` cleans; a random value is read back, never
  guessed (a one-time code is taken from `RecordingOtpSender`). A feature test starts from a clean
  database (`RefreshDatabase`) and sends mail to the array driver only. The suite has no slow or property-based tests today; one that is
  added sets its timeout, or its number of runs and its seed, so a failure reproduces.
- **The API's responses are checked against the contract without asking.** Every response a
  feature test gets from `/api/v1/…` goes through `tests/Support/OpenApi/ResponseValidator`, called
  by `Tests\TestCase::createTestResponse()`: it finds the route's operation and the status in
  `docs/api/openapi.json`, resolves the `$ref`s, validates the body against the schema of its media
  type with `opis/json-schema` (JSON Schema 2020-12, the dialect of OpenAPI 3.1), and checks that
  each header the document marks `required` is there and matches its schema
  ([ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md)). A test of a new route or a new
  status therefore fails until the document describes it; fix the document, never the helper. A
  header a response documents is a `$ref` to `components/headers`, or the helper refuses it; a
  response documented without `content` must have an empty body; and a route that does not exist
  must answer a `Problem`.
- Literal numbers and strings are fine in tests: they are the readable form of a case. Tests are
  exempt from the magic-number check, not from PHPStan or PHP_CodeSniffer.
- PHPStan checks the application's exceptions in tests too: a named helper function or a method of
  `tests/Support/` that throws one, or lets one escape, declares it with `@throws ... when ...`,
  even when its fixed values never trigger it. Pest's closures are not named and need none.

## What each phase must test

| Phase | Tests |
| --- | --- |
| L0 foundation | The welcome page and the health route; the `context:*` commands; the local sniffs on their fixtures |
| L1 tenancy | A company's data is never read through another company; plans limit the modules |
| L2 customers | Phone sign-up with a one-time code (expiry, rate limit, the development adapter); following a company |
| L3 check-in | Levels reached at their thresholds; the cashback percentage each level sets |
| L4 wallet | The balance is the sum of the ledger; no entry is ever changed; concurrent debits cannot overdraw |
| L5 vouchers | One redemption per voucher; codes that expire or run out |
| L6 memberships | Subscriptions through the payment port's development adapter; benefits while active only |
| L7 notifications | Opt-out respected per channel; the development adapters record what was sent |
| L8 back office | Staff reach only the companies they are assigned to; every action authorised |

## Today

The welcome page and the health route, the `context:*` commands and their classes, the local
PHP_CodeSniffer sniffs on their fixtures (`tests/Unit/CodingStandardTest.php`: `TodoWithIssue` and
`SummarySentence`), and L1's tenancy:
- the domain's rules (plans, modules, roles, a company's staff: its limit and its last owner) and
  the use cases on the in-memory adapters of `tests/Support/Tenancy/` (`TenancyKit` builds two
  companies): one person acting at two companies with a role at each, an existing account assigned
  without a new password, the staff limit per company, a removal that keeps the account, sign-in
  refused with no assignment left, two owners removing each other, a role changed at one company
  only, and the last owner never demoted, by themselves either;
- the contracts of `CompanyRepository` and `StaffRepository` (assignments per company, one per pair,
  removing one keeps the account and the others, a role changed at one company only);
- the migration that moves `users.company_id` and `role` into `company_staff`, back and forth
  (`tests/Feature/Migrations/CompanyStaffMigrationTest.php`, on a database of its own);
- the back office over HTTP (`tests/Feature/BackOffice/TenancyTest.php`): every route of a company
  the person is not on answers 404, forged `PUT`, `PATCH` and `DELETE` included; company A never sees, adds to,
  changes the roles of or removes from company B's staff, whatever ids the request carries; the list of companies and its
  `303` to the only one; the roles at each company; only an owner changing a role, never the last owner's;
  the plan's staff limit; a `module:` route
  answering only while the module is on and the company active; the `303` after every successful
  form ([ADR 0006](adr/0006-back-office-html-routes.md)); the demo seed;

and L2's customers:
- the values and the code policy (`tests/Unit/Domain/Customer/`) and the use cases on the in-memory
  adapters of `tests/Support/Customer/` (`CustomerKit`, with a `FixedClock` and a
  `RecordingOtpSender` that keeps the codes sent);
- the contracts of `CustomerRepository`, `CodeChallenges` and `Following` (its pages, their next
  cursor and a stable order for companies followed in the same instant);
- the API over HTTP (`tests/Feature/Api/CustomerApiTest.php`): sign-up, follow and deletion; the
  code's expiry and both rate limits; each customer reaching only their own account; a staff session
  not opening the API; `Cache-Control: private, no-store` on the customer's data; `/me`'s `ETag`,
  the `304` on `If-None-Match`, the merge-patch that keeps a field left out and erases a `null`, and
  the 428, 412 and 415 of a patch without `If-Match`, with a stale one or as plain JSON; the pages of
  `/me/followed-companies` with `next_cursor` and `Link`, and the 422 of a `limit` or `cursor` it cannot use
  (every patch goes through the helper `patchMe()`, which sends the merge-patch type and the current tag); and `OpenApiTest`,
  which keeps `docs/api/openapi.json` in step with the routes, every response naming `X-Request-Id`
  and every error a problem document;
- the SMS of the codes through message-gateway ([ADR 0009](adr/0009-sign-in-codes-through-message-gateway.md)):
  `tests/Feature/Infrastructure/GatewayOtpSenderTest.php`, the adapter's contract over
  `Http::fake()` (every request body and `Idempotency-Key` checked by `Tests\Support\OpenApi\GatewayContract`
  against the pinned gateway document in `tests/Fixtures/message-gateway/openapi.json`; every answer
  of the mapping; the key stable per challenge and never the code; the code in no log line, header,
  metadata or exception, read through `Tests\Support\RecordingLogger`), and
  `tests/Feature/Api/GatewayCodeTest.php`, `POST /auth/codes` with `OTP_SENDER=gateway`: the `503`,
  `429` and `422` it answers, a failed send kept out of the phone's limit, and the provider refusing
  to start without the gateway's settings; `FailingOtpSender` in `tests/Support/Customer/` for the
  use case;
- the API's errors (`tests/Feature/Api/ProblemDetailsTest.php`): 401, 404 (an unknown route
  included), 405, 406, 415, 422 with a pointer per field, 429 with `Retry-After` and the `RateLimit`
  headers only, and a 500 that shows nothing but the request id, even in debug mode; the
  `X-Request-Id` kept when well formed, replaced when not, and set on back-office pages; `Problem`
  and its pointers in `tests/Unit/Http/Problems/`;
- strict requests (`tests/Feature/Api/StrictRequestsTest.php`): on every route that reads input, a
  body field or query parameter the route does not name is a 422 with its own `pointer` (the full
  path when nested, `/location/altitude`) or `parameter`, listed with the other invalid fields; a
  route that reads no input refuses any; a body that is not valid JSON is a 400 `invalid_request`;
  nothing is written either way, and a merge patch still erases a `null`;
- **every response of the API feature tests is checked against `docs/api/openapi.json`**:
  `Tests\TestCase::createTestResponse()` hands each `/api/v1` response to
  `tests/Support/OpenApi/ResponseValidator`, which finds the operation and the status, resolves the
  `$ref`s and validates the body and the required headers with `opis/json-schema` (JSON Schema
  2020-12). An undocumented status, header or field fails the test that met it; a route that does
  not exist must answer a `Problem`;

and L3's check-in and levels:
- the rules (`tests/Unit/Domain/CheckIn/`): the cooldown rejecting a repeated check-in until it is
  over, staff confirmation, the geofence and the distance it measures, each level reached at its
  threshold of check-ins or spend with the cashback it sets, and the ladders refused;
- the use cases on the in-memory adapters of `tests/Support/CheckIn/` (`CheckInKit`, on top of
  `CustomerKit`, with `RecordingDomainEvents`): levels climbed and `LevelReached` published at each
  threshold, `CheckInRecorded` before it, new thresholds followed at once, only confirmed check-ins
  counted, staff reaching only their company's check-ins, and the follow, module and role checks;
- `LaravelDomainEvents` dispatching an event through Laravel
  (`tests/Feature/Infrastructure/LaravelDomainEventsTest.php`);
- the contracts of `CheckIns`, `Standings` and `LoyaltyRules`, the same cases on the in-memory
  adapters and on MySQL;
- the check-in and level routes over HTTP (`tests/Feature/Api/CheckInApiTest.php`): the gate
  (company active, module on, followed), the cooldown, the geofence, staff confirmation leaving a
  check-in pending, and the level and cashback a confirmed check-in reaches;

and L4's wallet:
- the values (`tests/Unit/Domain/Wallet/`: the purchase reference, a purchase of nothing refused,
  a purchase sent again told from another, what each entry kind does to the balance) and the
  cashback rounded down, never overflowing (`tests/Unit/Domain/CheckIn/CashbackRateTest.php`);
- `CreditCashback` on `WalletKit`: the credit at the level before the purchase and the spend
  counted, a replay answered with the first entry and nothing credited or counted again, another
  customer or amount under a reference refused, the same reference at two companies, a purchase
  below every level recorded as a credit of nothing, and the module, suspension, unknown phone and
  follow checks;
- the contract of `WalletLedger` (the balance as the sum of each wallet's entries, an entry found by
  company and reference, a reference refused the second time whoever the customer, case-sensitive
  references), and what only the Eloquent adapter does
  (`tests/Feature/Infrastructure/Persistence/EloquentWalletLedgerTest.php`): no balance column, signed
  rows summed, an entry that cannot be updated or deleted, one wallet per pair, a ledger that keeps
  its company from being deleted;
- the same purchase on two MySQL connections (`tests/Feature/Contracts/ConcurrentPurchasesTest.php`):
  the second waits for the first's wallet lock, does not wait at another company, and then gets the
  first entry, leaving one;
- the purchases over HTTP (`tests/Feature/BackOffice/PurchaseTest.php`): every role recording one
  with `303`, the credit at the level before the purchase, a replay credited once, each refused value
  on its field, 403 with cashback off or the company suspended, and 404 at another company's URL.

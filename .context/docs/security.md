---
type: doc
name: security
description: The rules every phase follows, the checks that guard them, and how to report a vulnerability
category: security
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Security

## Rules

- **Tenancy is explicit.** Every query that reads or writes a company's data is scoped to the company
  of the request; a company's id never comes from a field the client can choose freely without an
  authorisation check. Each phase tests access to another company's data being denied. In the back
  office the company is in the URL, and the `acting` middleware answers 404 unless the signed-in
  person has an assignment to it ([ADR 0007](adr/0007-staff-in-several-companies.md)); a route that
  acts on a company sits in that group.
- **The customer comes from the session or the token**, never from an id in the request.
- **Money is an append-only ledger.** A wallet's balance is never written directly; refunds and
  corrections are new entries, so every movement can be audited.
- **Secrets live only in `.env`** (git-ignored). `.env.example` holds development values for the
  local Docker stack and nothing else.
- **External services sit behind ports with development adapters**: no real SMS, payment or push
  account is needed to run or test the app.
- Passwords and one-time codes are hashed; one-time codes expire and are rate-limited. A code is
  six digits from `random_int`, kept as an HMAC-SHA256 under the app key, valid for five minutes
  and five wrong guesses; only a phone's latest code works; a phone gets three codes in fifteen
  minutes and an address ten sign-in requests a minute. A refused code gets one answer whatever the
  reason ([ADR 0003](adr/0003-customers.md)).
- **A one-time code is a secret everywhere.** It is never logged (outside the development
  `LogOtpSender`), never in metadata, a header or an exception's message, and
  `#[SensitiveParameter]` marks it on every signature. Through message-gateway it travels only in the
  SMS text, under an `Idempotency-Key` hashed from the challenge's random reference; the gateway keeps
  the text for its retention period, accepted because the code is single-use and lives five minutes.
  `GatewayOtpSenderTest` checks every gateway answer for it
  ([ADR 0009](adr/0009-sign-in-codes-through-message-gateway.md)).
- **The gateway's API key lives in `.env`** (`MESSAGE_GATEWAY_API_KEY`), and the app refuses to
  start with `OTP_SENDER=gateway` without it or its URL.
- **The customer API reads tokens only.** Sanctum's personal access tokens, prefixed `loyalty_`,
  live sixty days and are revoked per device on sign-out and all at once when the account is
  deleted; a back-office session never opens the API.
- **Deleting an account erases the personal data** (phone, name, birth date, CPF) and keeps an
  anonymous row, so the ledger still adds up (LGPD).
- **An API error shows nothing internal.** Every error under `api/*` is a problem document of a
  fixed code with a fixed detail; a `500` carries only the request id, whatever `APP_DEBUG` says, and
  the exception goes to the log with the same `request_id`
  ([ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md)).
- **A `500` never exposes internals.** Its body is the fixed `internal_error` problem: no exception
  message, class, stack trace, SQL or file path, even with `APP_DEBUG=true` (`ProblemRenderer` never
  reads the exception's message). The `request_id` is the only link to what happened; whoever
  reports the error quotes it, and the log entry carries the same id.
- **Every request has an id.** `AssignRequestId` runs first, globally, so every response, a back-office
  page and a `404` for an unknown route included, carries `X-Request-Id`, and every log line written
  during the request carries it as `request_id` (Laravel's `Context`).
- **A client's `X-Request-Id` is echoed only when well formed** (1 to 128 characters of printable
  ASCII, no spaces); anything else is replaced with a UUIDv7, so a header never carries a client's
  arbitrary bytes into a response or a log line. A client's id is a correlation aid, never trusted
  for anything else: it is not unique, and no decision is made on it.
- **The customer's data is never cached**: the signed-in routes send `Cache-Control: private, no-store`.
- CSRF protection on every state-changing web route; rate limits on sign-in and code requests.
- Every query goes through Eloquent or the query builder with bindings; no SQL is built from strings.

## Checks

| Check | Where |
| --- | --- |
| Known vulnerabilities in Composer packages | `audit` CI job (`composer audit`) |
| Known high or critical vulnerabilities in runtime npm packages | `npm-audit` CI job (`--omit=dev`) |
| Static analysis of the JavaScript and the workflows | CodeQL (`.github/workflows/codeql.yml`) |
| Dangerous PHP (`eval`, `exit`, debug output) | PHP_CodeSniffer `Generic.PHP.ForbiddenFunctions`, PHPMD |
| Type confusion, loose comparisons | PHPStan max + `phpstan-strict-rules` |
| Dependency updates | Dependabot (Composer, npm, GitHub Actions, Docker), weekly |
| Secrets pushed by mistake | GitHub secret scanning and push protection |
| Code expiry, guesses, rate limits, one customer per token | `tests/Unit/Application/Customer/`, `tests/Feature/Api/CustomerApiTest.php` |
| A `500` with nothing but the request id, even in debug mode; `X-Request-Id` kept or replaced | `tests/Feature/Api/ProblemDetailsTest.php` |
| A wallet's balance as the sum of its ledger, entries never updated or deleted, a purchase credited once, another company's purchases not found | `tests/Feature/Contracts/WalletLedgerTest.php`, `tests/Feature/Infrastructure/Persistence/EloquentWalletLedgerTest.php`, `tests/Feature/Contracts/ConcurrentPurchasesTest.php`, `tests/Feature/BackOffice/PurchaseTest.php` |

CodeQL has no PHP analyser; the PHP code is covered by the static analysis above.

## Reporting a vulnerability

Privately, through GitHub's private vulnerability reporting; see [SECURITY.md](/SECURITY.md).

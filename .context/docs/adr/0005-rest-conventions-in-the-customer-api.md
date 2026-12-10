# 0005. The customer API follows the REST conventions: problem details, request ids, IETF rate-limit headers, conditional merge-patch and cursors

- Status: accepted
- Date: 2026-12-06
- Issue: [#46](https://github.com/NicollasFrazao/loyalty-platform/issues/46), part of [#45](https://github.com/NicollasFrazao/loyalty-platform/issues/45)

## Context

[api-conventions.md](../api-conventions.md) is now the normative standard for every HTTP route of
this repository. The customer API (L2, [ADR 0003](0003-customers.md)) already has `/v1`, snake_case
JSON and an OpenAPI 3.1 document, but it answers errors with Laravel's `{ message, errors }`, sends
the `X-RateLimit-*` headers, has no request id, replaces the whole profile on `PATCH /me` without
any precondition, and returns `/me/followed-companies` in one unbounded list. Its OpenAPI test only checks
that every route is described, not that the responses match the document.

The guide leaves some choices to each repository: the base of the problem `type` URIs, the list of
error codes, how a request id is accepted, how an `ETag` is computed, and the tool that validates
responses. The `customers` table has no version column. The API is pre-release: no client is in
production yet.

## Decision

- **Errors are problem details** (RFC 9457), `application/problem+json`, on every route under
  `api/*`, with `type`, `title`, `status`, `detail`, `code` and `request_id`; validation failures add
  `errors[]` of `{ pointer, detail }`, each pointer a JSON Pointer into the body (`/birth_date`).
  - `type` is a relative URI under **one base, `/problems/`**, named after the code in kebab-case
    (`/problems/validation-failed`). `docs/api/openapi.json` documents each one.
  - `code` comes from a **fixed list**; a new one changes this record and the OpenAPI document in the
    same pull request:

    | `code` | Status |
    | --- | --- |
    | `invalid_request` | 400 |
    | `unauthenticated` | 401 |
    | `forbidden` | 403 (an `AuthorizationException`, an origin mismatch) |
    | `not_found` | 404 (an unknown route included) |
    | `method_not_allowed` | 405 |
    | `not_acceptable` | 406 |
    | `conflict` | 409 (a check-in within the company's cooldown, with `allowed_from`) |
    | `precondition_failed` | 412 |
    | `content_too_large` | 413 (a body over PHP's `post_max_size`) |
    | `unsupported_media_type` | 415 |
    | `validation_failed` | 422 (a refused one-time code included) |
    | `precondition_required` | 428 |
    | `too_many_requests` | 429 |
    | `internal_error` | 500, with no message, trace or SQL, whatever `APP_DEBUG` says |
    | `service_unavailable` | 503 (maintenance mode included), keeping `Retry-After` |

  - The back office keeps Laravel's HTML rendering ([ADR 0006](0006-back-office-html-routes.md)).
- **`X-Request-Id` on every response.** A client's id is kept when it is well formed (a UUID, or a
  short token of printable ASCII within a length limit); otherwise the id is generated (UUIDv7). The
  id goes into the log context and into problem details as `request_id`.
- **Rate limits use the IETF httpapi headers** `RateLimit-Policy` and `RateLimit`, from named
  limiters (`auth` on the sign-in routes, `customer` on the rest), instead of `X-RateLimit-*`; a
  `429` keeps `Retry-After`.
- **`PATCH /me` is a JSON Merge Patch** (`application/merge-patch+json`, RFC 7396): a field left out
  keeps its value, `null` erases it. It **requires `If-Match`** (`428` without it, `412` when stale),
  since it edits personal data by hand.
  - The `ETag` is **strong and a hash of the representation** that `GET /me` returns: no version
    column is added to `customers`. `GET /me` answers `304` on a matching `If-None-Match`.
  - The check and the write are not atomic. The race is accepted: only the customer edits their own
    profile.
- **Collections use opaque cursor pagination**, as the guide sets it (`limit`, `cursor`,
  `next_cursor`, `Link: rel="next"`): `/me/followed-companies` first. Http owns the cursor's encoding; the
  domain sees a position, never the string.
- **Responses are validated against the OpenAPI document in the tests** with `opis/json-schema`
  (JSON Schema 2020-12, the dialect of OpenAPI 3.1), as a development dependency behind a small test
  helper in `tests/Support/` that finds the operation and status, resolves `$ref`s and checks the body
  and the required headers. Every response of the API feature tests goes through it.
- **The sign-in resources are `auth/codes` and `auth/tokens`.** `POST /auth/codes` answers `201`
  with **no body and no `Location`**, an exception to the guide's "201 with `Location` and the
  resource": a code is secret and never read back, so it has no URL, and any body about it could
  tell whether the phone has an account. `POST /auth/tokens` answers `201` with the token and
  `Location: …/auth/tokens/current`, the token once the client signs with it, which
  `DELETE /auth/tokens/current` revokes. The old paths (`auth/code`, `auth/token`) answer `404`,
  with no redirect or alias.
- **The API stays at `/v1`** through these breaking changes (renamed routes, the error body,
  merge-patch): no client is in production, so a `/v2` would only carry a dead `/v1`.

### Exceptions that remain

The audit that closed [#45](https://github.com/NicollasFrazao/loyalty-platform/issues/45)
([#51](https://github.com/NicollasFrazao/loyalty-platform/issues/51), 2026-12-07) walked
`routes/api.php` and `docs/api/openapi.json` against the guide. Everything else conforms; these
departures stay, each for the reason given. Those with a `TD-` id are gaps meant to close, tracked in
[tech-debt.md](../tech-debt.md); the others are kept on purpose.

| Rule of the guide | What the API does | Why |
| --- | --- | --- |
| Ids are opaque strings | `id`, `company_id` and the path parameter `{company}` are integers | They are the table's keys and the domain's identifiers are integers; making them strings is a breaking change of every body for no client yet. TD-13 |
| Money is `{ amount, currency }` in minor units | `GET …/level` answers `spent_cents`, an integer with no currency | A company's spend is counted in its one currency and the domain's `Money` has no currency yet; the wallet (L4, #5) brings one. TD-13 |
| `POST` that creates answers `201` with `Location` | `POST /auth/codes` answers `201` with no body and no `Location` | Recorded above: a code is secret and has no URL |
| `POST` that creates answers `201` with `Location`, and accepts `Idempotency-Key` | `POST …/check-ins` answers `201` without `Location`, and no `POST` accepts `Idempotency-Key` | There is no `GET` of one check-in to point at. A repeated check-in is refused by the cooldown (`409`) under a row lock, a repeated code costs one of the phone's three codes, and a repeated token request finds its code used; no duplicate is costly yet. TD-09 |
| `PUT` answers `200` or `201` with the resource | `PUT /me/followed-companies/{company}` answers `204` | Following a company has no representation of its own: the company is read through `GET /me/followed-companies` |
| `DELETE` of an unknown id is `404` | `DELETE /me/followed-companies/{company}` answers `204` for a company the customer does not follow | The customer asks for a state, "not following"; it holds either way, and the answer does not tell which companies exist |
| A single resource carries an `ETag`; `PUT`, `PATCH`, `DELETE` honour `If-Match` | Only `/me` has an `ETag`; `GET …/level` has none, and `If-Match` is ignored on every `PUT` and `DELETE` | The follow and the token have no representation to tag; deleting the account erases whatever version it had; the level is computed on every read and cannot be changed, so a conditional `GET` saves only bytes. TD-15 for the level |
| The OpenAPI document is served at `/api/v1/openapi.json` and the gate lints it | It is a file of the repository only; the gate checks it through `OpenApiTest` and the response validator, with no OpenAPI linter | No client fetches it yet. TD-16 |
| A route on its way out sends `Deprecation`, `Sunset` and a `Link` to its replacement for at least one minor release | Renamed routes are removed at once and their old paths answer `404`: `auth/code`, `auth/token`, `/me/companies` | The API is pre-release and no client is in production, so a deprecation window would only serve a client that does not exist. It ends with the first client in production: from then on, a route is removed only after that window |
| Operational routes are outside `/v1` | `/up` | Conforms: Laravel's health route, outside `/v1` and outside the contract, used by the container's health check |

A new route that departs from the guide adds its row here, and links this record from its OpenAPI
description, in the pull request that adds it.

## Alternatives considered

- **Keeping Laravel's `{ message, errors }`.** It has no stable code to switch on and differs from
  every other repository that follows the guide.
- **Absolute `type` URIs on a public domain.** The API has no documentation site to resolve them;
  relative URIs under one base are valid by RFC 9457 and documented in the OpenAPI document.
- **Always generating the request id.** It breaks a trace that started in the app or a gateway; a
  well-formed client id is kept, and a malformed one is never echoed.
- **A version column (or `updated_at`) as the `ETag`.** It needs a migration, and `updated_at` has
  one-second resolution; a hash of the representation changes exactly when what the client saw does.
- **Offset pagination.** Pages shift when a company is followed or unfollowed between requests, and
  a large offset scans what it skips.
- **`league/openapi-psr7-validator`.** It supports OpenAPI 3.0 only; this document is 3.1.

## Consequences

- Clients switch on `code` and read `request_id` from any error; a new kind of error is a change to
  this record.
- Every route of the API must be described with its errors, headers and examples, or the response
  validator fails the build.
- Writing `/me` costs a read first (the `If-Match` check), and a client must `GET` before it patches.
- The changes landed in the sub-issues of [#45](https://github.com/NicollasFrazao/loyalty-platform/issues/45)
  (#47 to #51); where the API still departs from the guide is the table "Exceptions that remain".

## History

- 2026-12-09: [#69](https://github.com/NicollasFrazao/loyalty-platform/issues/69) closed TD-14 and
  removed its two exceptions, "Requests are strict" and "A body that cannot be read is a `400`":
  every API request refuses a field or query parameter its rules do not name with `422`, and
  `NegotiateJson` answers `400 invalid_request` to a body that is not valid JSON.
- 2026-12-10: [#72](https://github.com/NicollasFrazao/loyalty-platform/issues/72) added the
  exception "A route on its way out sends `Deprecation`, `Sunset` and a `Link`": the renames of
  [#46](https://github.com/NicollasFrazao/loyalty-platform/issues/46) (`auth/code`, `auth/token`)
  and [#59](https://github.com/NicollasFrazao/loyalty-platform/issues/59) (`/me/companies`) removed
  the old paths at once, which answer `404`. The exception ends with the first client in
  production.

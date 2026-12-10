# Loyalty Platform

A multi-tenant loyalty platform for local businesses: customers check in, climb levels that set
their cashback, keep a wallet per company, redeem vouchers and join paid membership clubs.

> **Being built phase by phase** in Laravel 13 with a layered architecture; the plan and its phases
> are in [#11](https://github.com/NicollasFrazao/loyalty-platform/issues/11).

## Status

L0, the foundation: a Laravel 13 (PHP 8.4) skeleton on Docker (app, queue worker, MySQL 8.4,
Mailpit) with the full quality gate in CI and the context base for people and coding agents. L1,
tenancy: companies with a plan and modules, and a back office where each company's staff (owner,
manager, operator) see and change only their own company. Demo: `owner@corner-bar.example`,
password `password`. L2, customers: sign-up with a one-time code, a profile and the companies a
customer follows, through the customer API. L3, check-in and levels: customers check in and climb
the levels that set their cashback.

## Running locally

Requirements: Docker with Compose v2; Node.js 22 for the git hooks and the JavaScript checks.

```bash
make up        # app on http://localhost:8000, Mailpit on http://localhost:8025; installs, migrates and seeds on first run
make install   # Composer and npm dependencies and the git hooks
make gate      # every check CI runs
```

`make help` lists the other targets (`test`, `coverage`, `lint`, `analyse`, `sh`, `down`...).

## Customer API

The customer app's API is served under `/api/v1`, described in
[`docs/api/openapi.json`](docs/api/openapi.json) (OpenAPI 3.1) and built to the
[API conventions](.context/docs/api-conventions.md):

| Route | What it does |
| --- | --- |
| `POST /auth/codes` | Sends a one-time code to a phone (`201`, no body) |
| `POST /auth/tokens` | Exchanges the code for a bearer token (`201`, `Location: …/auth/tokens/current`) |
| `DELETE /auth/tokens/current` | Signs this device out |
| `GET`, `PATCH`, `DELETE /me` | Reads the profile with its `ETag`, changes it with a JSON Merge Patch under `If-Match`, deletes the account |
| `GET /me/followed-companies` | The companies followed, a page at a time (`limit`, `cursor`, `next_cursor`, `Link: rel="next"`) |
| `PUT`, `DELETE /me/followed-companies/{company}` | Follows a company, stops following it |
| `POST /me/followed-companies/{company}/check-ins` | Checks in at a company |
| `GET /me/followed-companies/{company}/level` | The level and cashback reached at a company |

Bodies are JSON (`application/merge-patch+json` for `PATCH /me`). Every response carries
`X-Request-Id` and the `RateLimit` and `RateLimit-Policy` headers; every error is a problem details
document (`application/problem+json`) with a stable `code` and the `request_id`. The development
workflow has [examples with `curl`](.context/docs/development-workflow.md#first-run).

## Architecture

`app/` is split into `Domain` (no framework), `Application` (use cases), `Infrastructure` (Eloquent,
queues, the adapters of external services) and `Http`, with the dependency rules enforced by Deptrac
in CI. See [ADR 0001](.context/docs/adr/0001-layered-architecture.md) and
[`.context/docs/architecture.md`](.context/docs/architecture.md).

## Quality gate

Every check is its own CI job and a required status check:

- Pint and PHP_CodeSniffer (doc comments and readability);
- PHPStan at max (Larastan, strict rules, cognitive complexity ≤ 15, dead code), PHPMD and magic
  numbers;
- Rector (dry run), Deptrac and composer-unused;
- Pest with 80% coverage, and `composer audit`;
- ESLint (with the Sonar rules), knip and `npm audit`;
- a Docker smoke test, the context surfaces check, commitlint and CodeQL.

Details in [`.context/docs/tooling.md`](.context/docs/tooling.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). The knowledge base for people and coding agents starts at
[`.context/docs/README.md`](.context/docs/README.md).

## License

[MIT](LICENSE).

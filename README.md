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

## Sign-in codes through a local message-gateway

By default (`OTP_SENDER=log`) a one-time code is written to `storage/logs/laravel.log`. With
`OTP_SENDER=gateway` it is sent by SMS through
[message-gateway](https://github.com/NicollasFrazao/message-gateway)'s `POST /v1/messages`, expiring
with the code ([ADR 0009](.context/docs/adr/0009-sign-in-codes-through-message-gateway.md)). While
the gateway runs simulated providers, the message is visible in the gateway rather than on a phone.

1. Run the gateway next to this stack (Node.js 22; its ports, 3000, 5432, 6432 and 6379, do not
   clash with this one's):

   ```bash
   git clone https://github.com/NicollasFrazao/message-gateway && cd message-gateway
   npm ci
   docker compose up -d --wait                          # PostgreSQL, PgBouncer and Redis
   npm run migrate
   npm run account:create -- --name "Loyalty Platform"  # prints the account's API key (mgw_...), once
   npm run start:api                                    # http://localhost:3000
   npm run start:worker                                 # in another terminal: delivers the messages
   ```

2. Point this platform at it, in `.env`, and restart the app so it reads them:

   ```dotenv
   OTP_SENDER=gateway
   MESSAGE_GATEWAY_URL=http://host.docker.internal:3000
   MESSAGE_GATEWAY_API_KEY=mgw_...
   ```

   ```bash
   docker compose up -d --force-recreate app
   ```

   The app refuses to start with `OTP_SENDER=gateway` and no URL or key.

3. Ask for a code, and find it as a message in the gateway:

   ```bash
   curl -i -X POST localhost:8000/api/v1/auth/codes -H 'Content-Type: application/json' \
     -d '{"phone": "+5511912345678"}'                    # 201, no body
   curl -s -H 'Authorization: Bearer mgw_...' 'localhost:3000/v1/messages?channel=sms&limit=1'
   # {"data":[{"channel":"sms","recipient":"+5511912345678","content":{"text":"Your Loyalty Platform code is …"},
   #   "metadata":{"purpose":"sign_in_code"},"expires_at":"…five minutes after the request…",…}],…}
   ```

If the gateway is down or slow, `POST /auth/codes` answers `503` with `Retry-After`, and the code
does not count against the phone's three codes in fifteen minutes; a throttled gateway's `429` is
passed on with its `Retry-After`.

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

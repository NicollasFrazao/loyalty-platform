---
type: doc
name: development-workflow
description: Docker setup, day-to-day make targets and recipes
category: workflow
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Development workflow

The rules are in [development-conventions.md](development-conventions.md); this file is the how-to.

## Requirements

- Docker with Compose v2. PHP, Composer and MySQL run in containers; the host does not need them.
- Node.js 22 on the host, for the git hooks (husky, lint-staged, commitlint), ESLint, knip and Vite.

## First run

```bash
git clone https://github.com/NicollasFrazao/loyalty-platform.git && cd loyalty-platform
make up          # builds the image, starts app, queue, MySQL and Mailpit, waits until http://localhost:8000 answers
make install     # Composer and npm dependencies, and the git hooks
```

`make up` alone is enough to see the welcome page: on a fresh clone the app container's entrypoint
(`docker/app/entrypoint.sh`) runs `composer install`, copies `.env.example` to `.env`, generates the
app key and runs the migrations and the seeders (`migrate --seed`) before starting the server.

The seeders add two demo companies with their staff (see [ADR 0002](adr/0002-tenancy.md)).
Customers sign up through the API; in development the one-time code is written to the log
(`OTP_SENDER=log`, the default; the README says how to send it through a local message-gateway
instead):

```bash
curl -i -X POST localhost:8000/api/v1/auth/codes -H 'Content-Type: application/json' \
  -d '{"phone": "+5511912345678"}'                         # 201, no body
docker compose exec app sh -c 'grep "One-time code" storage/logs/laravel.log | tail -n 1'
curl -i -X POST localhost:8000/api/v1/auth/tokens -H 'Content-Type: application/json' \
  -d '{"phone": "+5511912345678", "code": "<the code>", "device": "curl"}'
# 201 {"token": "loyalty_…", "token_type": "Bearer"}, Location: …/api/v1/auth/tokens/current
```

The API is described in [`docs/api/openapi.json`](/docs/api/openapi.json) and follows
[api-conventions.md](api-conventions.md). A body is JSON (`Content-Type: application/json`, or
`application/merge-patch+json` for `PATCH /me`); anything else is a `415`.

### Try the signed-in routes

```bash
TOKEN=loyalty_…   # the token above
AUTH="Authorization: Bearer $TOKEN"

curl -i localhost:8000/api/v1/me -H "$AUTH"
# 200, ETag: "…", Cache-Control: private, no-store, X-Request-Id, RateLimit, RateLimit-Policy
curl -i localhost:8000/api/v1/me -H "$AUTH" -H 'If-None-Match: "<the etag>"'   # 304, no body

# A JSON Merge Patch: a field left out keeps its value, null erases it. If-Match is required.
curl -i -X PATCH localhost:8000/api/v1/me -H "$AUTH" \
  -H 'Content-Type: application/merge-patch+json' -H 'If-Match: "<the etag>"' \
  -d '{"name": "Ana", "document": null}'
# 200 with the profile and its new ETag; 428 without If-Match, 412 with a stale one

curl -i -X PUT localhost:8000/api/v1/me/followed-companies/1 -H "$AUTH"            # 204: following company 1
curl -i 'localhost:8000/api/v1/me/followed-companies?limit=1' -H "$AUTH"
# 200 {"data": [ … ], "next_cursor": "…"}, Link: <…/me/followed-companies?cursor=…&limit=1>; rel="next"
curl -i "localhost:8000/api/v1/me/followed-companies?limit=1&cursor=<next_cursor>" -H "$AUTH"
# the last page answers "next_cursor": null and no Link
```

Every error is a problem details document (`Content-Type: application/problem+json`,
[ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md)). Send your own `X-Request-Id` to
follow a request into the log; a malformed one is replaced:

```bash
curl -i -X PATCH localhost:8000/api/v1/me -H "$AUTH" -H 'X-Request-Id: my-trace-1' \
  -H 'Content-Type: application/merge-patch+json' -H 'If-Match: "<the etag>"' \
  -d '{"birth_date": "tomorrow"}'
# 422 {"type": "/problems/validation-failed", "title": "Validation failed", "status": 422,
#      "detail": "One or more fields are invalid; errors lists them.", "code": "validation_failed",
#      "request_id": "my-trace-1", "errors": [{"pointer": "/birth_date", "detail": "…"}]}
```

Mailpit catches every e-mail the app sends: http://localhost:8025 (`FORWARD_MAILPIT_PORT`). The
`queue` service runs `php artisan queue:work` once the app is healthy.

Ports: `APP_PORT` (default 8000) for the app and `FORWARD_DB_PORT` (default 33060) for MySQL
(user `loyalty`, password `loyalty`, database `loyalty`). Set them in the shell to change them. The image runs
as the host user (`UID`/`GID`, default 1000), so files it writes in the bind mount stay yours.

The tests use a second database on the same server, `loyalty_testing`, which MySQL creates when its
volume is new (`docker/mysql/initdb/`).

## Day to day

| Command | What it does |
| --- | --- |
| `make up` / `make down` | Start / stop the stack (the database volume is kept; `docker compose down -v` drops it, and the next `make up` seeds again) |
| `make sh` | Shell in the app container (`php artisan ...`, `composer ...`) |
| `make test` | Pest |
| `make coverage` | Pest with the 80% coverage gate |
| `make lint` | Pint (check), PHP_CodeSniffer, ESLint |
| `make fix` | Apply Pint, PHP_CodeSniffer and Rector fixes |
| `make analyse` | PHPStan, PHPMD, magic numbers, Rector dry run |
| `make architecture` | Deptrac |
| `make unused` | composer-unused and knip |
| `make audit` | `composer audit` and `npm audit` |
| `make context` | `php artisan context:check` |
| `make gate` | All of the above, as CI runs them |

`make help` lists the targets. Each target is a thin wrapper over a Composer or npm script, listed
in [tooling.md](tooling.md).

## Recipes

### Change the context base

1. Edit the file under `.context/docs/` (the index is `.context/docs/README.md`).
2. If the index changed: `docker compose exec app php artisan context:export`.
3. Commit the source and the three surfaces together; `context:check` runs in the hook and in CI.

### Add a Composer package

1. `docker compose exec app composer require vendor/package`.
2. If `app/` uses it, add its namespace to the `Vendor` layer in `deptrac.yaml`.
3. If nothing imports it by name (a framework plugin), say why in a `composer-unused.php` filter.

### Add a domain class

1. Put it in `app/Domain/<Context>/` ([architecture.md](architecture.md), "Where things go").
2. Write its unit test in `tests/Unit/Domain/<Context>/` first; unit tests never boot Laravel.
3. `make gate`.

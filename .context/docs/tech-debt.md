---
type: doc
name: tech-debt
description: Known gaps, with the reason each is still open and what closes it
category: debt
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Technical debt

Known gaps, each a decision with a reason. When one is picked up, it becomes an issue and its number
goes here. A `TODO` in the code names its issue (`TODO(#12): ...`); this table holds the gaps that are
decisions rather than tasks.

| Id | Gap | Why it is open | What closes it |
| --- | --- | --- | --- |
| TD-01 | No mutation testing | Coverage is the gate for now; mutation testing pays off once the wallet ledger exists | Infection on `app/Domain` after L4 (#5) |
| TD-02 | The Docker image is for development only (bind mount, Composer inside, no build stage) | Nothing is deployed | A production stage, at the release (L9, #10), if the app is hosted |
| TD-03 | The welcome page is Laravel's | The interface arrives with the back office and the customer flows | L8 (#9) |
| TD-04 | `minimatch` is forced to 11 through `overrides` in `package.json` | ESLint 10 and `eslint-plugin-sonarjs` ask for `^10`, and GHSA-g3hv-75wg-m249 is fixed only in 11.0.1 | Remove the override once both accept `minimatch` 11 |
| TD-05 | Staff members cannot recover a password or change their email address | L1's checklist is the tenancy rule; recovery needs mail templates and its own tests | L8 (#9), with the rest of the back office |
| TD-06 | One-time codes reach the log only (`LogOtpSender`); no SMS gateway adapter | No gateway account, and nothing is deployed | An `OtpSender` adapter for a gateway and its binding in `OneTimeCodeServiceProvider`, at the release (L9, #10) |
| TD-08 | The API maps an HTTP status outside ADR 0005's list of codes (a 402, a 410) to `500 internal_error`; 403, 409, 413 and 503 have their codes | No API route answers one yet, and a new code changes the ADR and the OpenAPI document together | The phase that adds the first route that needs one (the wallet's `402`, L4, #5) |
| TD-09 | `POST /api/v1/me/followed-companies/{company}/check-ins` answers 201 without a `Location` header (there is no `GET` for one check-in yet), and no `POST` of the API accepts `Idempotency-Key`, as [api-conventions.md](api-conventions.md) asks | The REST conventions (#45) left it, as [ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md#exceptions-that-remain) records: the row lock on the standing and the cooldown already stop a double submit from storing two check-ins, and no `POST` moves money yet | A `GET` of one check-in (with its `Location`), and `Idempotency-Key` with the first `POST` that moves money (the wallet, L4, #5) |
| TD-11 | `PATCH /api/v1/me` checks `If-Match` and then writes, not atomically: two patches sent at once with the same tag can both pass, and the later one wins | Accepted in [ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md): only the customer edits their own profile, and the `ETag` is a hash of the representation, with no version column to compare in the `UPDATE` | A version column on `customers` compared in the `UPDATE`, if another writer of the profile appears (the back office, L8, #9) |
| TD-12 | A failed validation of a back-office form redirects back with `302`, while a successful one answers `303` | Laravel's own redirect; every browser follows a `302` after a `POST` with a `GET`, and a `303` needs a renderer for the back office only ([ADR 0006](adr/0006-back-office-html-routes.md)) | The back office (L8, #9), if a form ever sends `PUT` or `DELETE` that fails validation in a client that replays the method |
| TD-13 | The customer API's ids (`id`, `company_id`, `{company}`) are integers, not opaque strings, and `spent_cents` has no currency, against [api-conventions.md](api-conventions.md)'s representations | Both are breaking changes of every body; the domain's `Money` has no currency yet ([ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md#exceptions-that-remain)) | Opaque ids before the first client is in production; money as `{ amount, currency }` with the wallet (L4, #5) |
| TD-15 | `GET /api/v1/me/followed-companies/{company}/level` carries no `ETag` and does not answer `304` | It is computed on every read and cannot be changed, so a conditional `GET` saves only bytes ([ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md#exceptions-that-remain)) | `EntityTag` on the level, when the app starts polling it |
| TD-16 | `docs/api/openapi.json` is not served at `/api/v1/openapi.json`, and the gate has no OpenAPI linter (it is checked by `OpenApiTest` and the response validator only) | No client fetches the document yet ([ADR 0005](adr/0005-rest-conventions-in-the-customer-api.md#exceptions-that-remain)) | A route that serves the file, and a linter in the gate, before the first client outside the repository |
| TD-17 | PHP_CodeSniffer still asks for a doc comment on a public constructor, which [development-conventions.md](development-conventions.md#doc-comments) exempts | `PEAR.Commenting.FunctionComment` has no option to skip constructors, and excluding its `Missing` code would drop the rule for every public method | A local sniff, or an override of PEAR's, that skips `__construct`, under #54 |
| TD-18 | Two owners of a company who remove or demote each other (or themselves) at the same moment can both pass `ensureOwnerRemainsWithout` or `ensureOwnerRemainsAs`, leaving the company without an owner | `RemoveStaffMember` and `ChangeStaffRole` read the staff and then write, not atomically ([ADR 0007](adr/0007-staff-in-several-companies.md)); it needs two owners acting within the same instant, and the platform can put an owner back | A lock on the company's `company_staff` rows (`lockForUpdate`) around the check and the write, in the repository, when the back office grows (L8, #9) |
| TD-10 | `CheckInRecorded` and `LevelReached` are published inside the check-in's (or the purchase's) transaction, so a listener could act on a check-in or a purchase that was then rolled back | No listener exists yet | Publishing after commit in `LaravelDomainEvents`, with the first listener (the wallet, L4, #5) |
| TD-19 | A ledger entry is refused an update or a delete by `EloquentWalletLedger`, which only inserts, and by `WalletEntryRecord`; a raw SQL `UPDATE` or `DELETE` of `wallet_entries` is not stopped by the database | Triggers that refuse them need a privilege the application's MySQL user lacks while binary logging is on ([ADR 0008](adr/0008-wallet-ledger.md)) | A MySQL user without `UPDATE` and `DELETE` on `wallet_entries`, or triggers created by an administrator, when the database is provisioned for production (L9, #10) |

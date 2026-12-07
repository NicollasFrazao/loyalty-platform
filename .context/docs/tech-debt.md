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
| TD-08 | The API maps an HTTP status outside ADR 0005's list of codes (a 402, a 409, a 410) to `500 internal_error`; 403, 413 and 503 have their codes | No API route answers one yet, and a new code changes the ADR and the OpenAPI document together | The sub-issue of [#45](https://github.com/NicollasFrazao/loyalty-platform/issues/45), or the phase, that adds the first route that needs one |
| TD-09 | `POST /api/v1/me/companies/{company}/check-ins` answers 201 without a `Location` header (there is no `GET` for one check-in yet) and does not accept `Idempotency-Key`, as [api-conventions.md](api-conventions.md) asks; its 403 and 409 answers have no `code` in ADR 0005's list (`forbidden` and `check_in_too_soon`, say), and `allowed_from` has no place in the problem body | L3b (#42) gave check-ins their storage and route; /v1 still answers as ADR 0003 describes until the REST conventions land. The row lock on the standing already stops a double submit from storing two check-ins | The REST conventions in the customer API (#45) |
| TD-10 | `CheckInRecorded` and `LevelReached` are published inside the check-in's transaction, so a listener could act on a check-in that was then rolled back | No listener exists yet | Publishing after commit in `LaravelDomainEvents`, with the first listener (the wallet, L4, #5) |

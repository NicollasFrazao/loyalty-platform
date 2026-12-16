# 0009. Sign-in codes go out by SMS through message-gateway, sent before their challenge is kept

- Status: accepted
- Date: 2026-12-16
- Issue: [#78](https://github.com/NicollasFrazao/loyalty-platform/issues/78)

## Context

Customers sign up and in with a six-digit code sent to their phone ([ADR 0003](0003-customers.md)).
Until now the `OtpSender` port had one adapter, `LogOtpSender`, which writes the code to the log
(TD-06): enough to develop, not to put a customer in front of the app.

[message-gateway](https://github.com/NicollasFrazao/message-gateway) is the portfolio's
multi-channel gateway. Its `POST /v1/messages` takes an SMS with an `Idempotency-Key`, an optional
`expires_at` after which the message is dropped rather than sent (message-gateway#121), and
`metadata`; it answers `201` with the message `queued`, or `rejected` when the recipient opted out,
and problem details otherwise. While it runs simulated providers, a code goes through the whole
gateway flow; once its SMS provider lands (message-gateway#119), it is a real SMS.

Three forces shape the adapter:

- The code is a secret and lives five minutes. A message delivered after that is useless, and the
  code must not leak into a log, an exception or the metadata.
- A phone gets three codes in fifteen minutes (`CodePolicy`). A code the gateway did not take must
  not use one of them up, or a gateway outage locks the customer out for fifteen minutes.
- The gateway can fail in many ways (throttling, outage, timeout, a refused key), and each needs an
  answer the app can act on.

## Decision

- **The port carries what a real delivery needs.** `OtpSender::send(PhoneNumber, code,
  CodeDelivery)`: `CodeDelivery` holds the challenge's `reference` and the code's `expiresAt`
  (`CodePolicy::expiryOf`). The reference is 128 random bits drawn by `HmacOneTimeCodes::issue()`
  next to the code (`IssuedCode::$reference`), apart from it; it names the challenge to the gateway
  and is not stored. The port declares the errors a channel can raise: `InvalidCustomerData` on
  `phone` (the phone cannot receive codes), `CodeDeliveryThrottled` and `CodeDeliveryUnavailable`,
  both with the seconds to wait. `LogOtpSender` takes the new signature and writes the expiry too.
- **`GatewayOtpSender`** (`app/Infrastructure/Customer/`) posts to `{MESSAGE_GATEWAY_URL}/v1/messages`
  with `Authorization: Bearer {MESSAGE_GATEWAY_API_KEY}`, a 3-second timeout (2 to connect), one
  retry on a connection error only, and the body:
  - `channel: sms`, `recipient` the phone in E.164;
  - `content.text` from `lang/<locale>/otp.php` (`otp.sms`, in `en` and `pt_BR`), naming the app,
    the code and the lifetime in minutes;
  - `expires_at` the code's expiry, RFC 3339 in UTC;
  - `metadata: {purpose: sign_in_code}`, never the code.
- **`Idempotency-Key` is `sha256("sign_in_code:" + reference)`.** The same for every attempt at the
  same challenge, so the retry, or any replay, never sends a second code; never derived from the code.
- **The answers map onto the use case's errors** (`GatewayAnswers`):

  | The gateway answers | The adapter raises | `POST /auth/codes` answers |
  | --- | --- | --- |
  | `201`/`202`, status `queued` | nothing | `201` |
  | `201`, status `rejected` (opted out), or `422` with the pointer `/recipient` | `InvalidCustomerData` on `phone` | `422 validation_failed`, `/phone` |
  | `429` | `CodeDeliveryThrottled` with its `Retry-After` | `429 too_many_requests`, the same `Retry-After` |
  | `409` (the key in flight), `5xx`, a timeout or a network error | `CodeDeliveryUnavailable` with its `Retry-After`, or 30 seconds | `503 service_unavailable`, `Retry-After` |
  | `401`/`403` | logged at `error`, `RuntimeException` | `500 internal_error` |
  | anything else (`400`, another `422`) | logged at `error`, `RuntimeException` | `500 internal_error` |

- **A code the gateway did not take is not kept.** `RequestCode` checks the phone's limit, issues the
  code, **sends it, and only then opens the challenge**. A send that throws leaves no row in
  `one_time_codes`, so it does not count against the three codes in fifteen minutes. There is no
  database transaction around the HTTP call.
- **The code is a secret everywhere.** It is in the message's text and nowhere else: not in a log
  line, the metadata, a header or an exception's message; `#[SensitiveParameter]` marks it on every
  signature, so a stack trace shows it redacted. `GatewayAnswers` sees only the gateway's answer, so
  nothing it logs or throws can carry it.
- **Chosen by configuration.** `OTP_SENDER` (`config/services.php`, `services.otp.sender`) is `log`
  by default and in the tests (`phpunit.xml`); `gateway` binds `GatewayOtpSender` in
  `OneTimeCodeServiceProvider`. The provider's `boot()` refuses to start when `OTP_SENDER` is
  neither, or is `gateway` without `MESSAGE_GATEWAY_URL` or `MESSAGE_GATEWAY_API_KEY`
  (`services.message_gateway.*`).
- **The contract is pinned.** `tests/Fixtures/message-gateway/openapi.json` is the gateway's own
  OpenAPI document (dumped with its `scripts/openapi-dump.ts`, kept to `POST /v1/messages`), naming
  the gateway commit in `info.x-pinned`. The adapter's tests check every request body and
  `Idempotency-Key` against it.

## Alternatives considered

- **Open the challenge and send inside one transaction, rolled back on failure.** It keeps the old
  order, but holds a database transaction open across an HTTP call of up to six seconds (two
  attempts), and leaves the same window the other way round: the gateway accepted, then the commit
  failed. Sending first needs no transaction and is tested on the in-memory ports.
- **Store the reference on the challenge.** It would let a later webhook find the challenge of a
  message, but delivery statuses coming back are out of scope; the reference lives as long as the
  request, which is as long as the key has to be stable.
- **Derive the idempotency key from the challenge's row id.** An auto-increment id is reused when a
  development database is reset, and the gateway answers `422` to a key reused with another body;
  a random reference never collides.
- **A dedicated error for a phone that cannot receive codes.** The API answers it as the validation
  error on `phone`, which `InvalidCustomerData` already is, through the controller's existing branch.

## Consequences

- **The window where the gateway accepted but the challenge was not kept.** If opening the challenge
  fails after the gateway took the message (the database is down at that instant), the phone gets a
  code that opens nothing and that did not count against its limit; asking again sends a new one.
  The opposite failure, a kept challenge whose code never went out, cannot happen.
- **A read timeout after the gateway queued the message.** The adapter waits three seconds for the
  answer. If the gateway queued the message but its answer arrives late, the request is answered
  `503` and nothing is kept, so the phone gets a code that opens nothing. This is likely more common
  than the database failure above. Asking again sends a new code, and the retry with the same
  `Idempotency-Key` within the request is not sent twice by the gateway.
- **The limit is checked before the send, not with it.** The three-codes rule is checked
  (`countSince`) before the HTTP call, and the challenge is written after it. Requests sent at the
  same time for one phone all see the old count during the call, up to about six seconds with the
  retry, where the gap used to be milliseconds. Each of them sends a paid SMS. The address limit
  (`throttle:10,1`) bounds this per address, though not across addresses. It is accepted for now:
  sign-in is the only caller, and the cost is visible in the gateway's messages. A per-phone lock
  around check, send and open, behind a port in Application, closes the gap if the cost shows up.
- **The gateway keeps the message's content**, the code included, for its retention period. It is
  accepted: the code is single-use and expires in five minutes, and only the platform's account
  reads its messages.
- Until message-gateway#119, the gateway delivers through simulated providers: the code is visible
  in the gateway (`GET /v1/messages`), not on a phone.
- A gateway outage answers `503` with `Retry-After`; the customer can retry at once without losing a
  code of their limit. The address limit (`throttle:10,1`) still counts the attempt.
- A change of the gateway's contract is caught when the pinned document is refreshed: the adapter's
  tests fail against the new copy.
- TD-06 is closed. A webhook for delivery statuses, and the L7 notifications and campaigns through
  the same gateway, belong to #60.

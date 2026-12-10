# 0004. Check-ins pass a company's anti-abuse rules, and levels are computed from a standing, never stored

- Status: accepted
- Date: 2026-12-05
- Issue: [#4](https://github.com/NicollasFrazao/loyalty-platform/issues/4)

## Context

A customer checks in at a company to say they came. Check-ins are what customers climb levels with,
and a level sets the cashback the wallet (L4) will credit, so a check-in is worth money: it has to
resist a customer tapping the button in a loop, or from home. Companies differ: a bar may trust its
customers, a restaurant may want a waiter to confirm each check-in, a shop in a mall may want the
phone to be inside its walls. Some companies rank customers by visits, others by what they spend.
Later phases (wallet, notifications) react to a check-in and to a level reached.

## Decision

- **The domain** (`app/Domain/CheckIn/`):
  - `Visit` (customer, company, moment, optional `Coordinates`) and `CheckIn` (a visit with an id
    and a `CheckInStatus`: pending, confirmed or rejected);
  - `CheckInRules`, per company: a **cooldown** from 1 minute to a week (twelve hours by default),
    the `Confirmation` (automatic, or by a staff member) and a `LocationPolicy`;
    `CheckInRules::admit()` decides on a visit: refused (`CheckInTooSoon`, `OutsideGeofence`),
    pending, or confirmed;
  - `Level` (name, threshold, `CashbackRate` in basis points) and `Levels`, a company's ladder of at
    most ten levels on one `LevelBasis`: confirmed check-ins, or cents spent;
  - `Standing`, a customer's progress at a company (confirmed check-ins and spend), and the
    `LevelCalculator` domain service that turns a standing into a level and a cashback;
  - the events `CheckInRecorded` and `LevelReached`, and the ports `CheckIns`, `Standings`,
    `LoyaltyRules` and `Shared\DomainEvents`.
- **The cooldown is per customer and company**, counted from the customer's latest check-in there
  that was not rejected: a pending check-in blocks the next one, a rejected one does not. It cannot
  be turned off.
- **The geofence is a pluggable policy.** `LocationPolicy` has two implementations: `AnyLocation`
  (the default) and `Geofence`, a circle of 20 m to 5 km around a point, which refuses a check-in
  without a location. Another policy (a QR code at the counter, a Wi-Fi network) is one more class.
- **Staff confirmation is a status.** A company that confirms check-ins gets them pending; any staff
  member of that company (`ReviewCheckIns`, scoped by `ActingStaff`) confirms or rejects each once.
  Only a confirmed check-in counts.
- **The level is never stored.** `LevelProgression` moves the standing when a check-in is confirmed
  (or, from L4, when spend is counted) and recalculates the level with the thresholds the company
  has now, before and after; when it climbed, it publishes `LevelReached`. Changing the thresholds
  changes every customer's level at once, without a migration of stored levels.
- **Events go through Laravel's dispatcher.** `LaravelDomainEvents` dispatches the event object
  itself, so a later phase reacts with an ordinary (possibly queued) listener of the event class.
  `CheckInRecorded` is published before the `LevelReached` it caused.
- **Customers check in only at companies they follow**, that are active and have the check-in module
  on (`CheckInGate`). Owners and managers set the rules and the levels (`ConfigureLoyaltyRules`).

## Alternatives considered

- **Storing the customer's level.** Cheap to read, but every change of thresholds would need a job
  to recompute every customer, and the stored value could disagree with the rules. A standing holds
  two counters; computing a level from at most ten thresholds costs nothing.
- **A boolean "requires confirmation" and nullable geofence columns read by the use case.** A
  boolean flag is what PHPMD refuses as an argument, and a use case that knows about circles cannot
  take a new kind of proof of presence without changing. The enum and the policy interface keep each
  rule in its own class.
- **Laravel's `RateLimiter` for the cooldown.** It forgets on a cache flush, and the cooldown is a
  business rule each company sets; it is counted from the stored check-ins.
- **Percentages as floats.** Cashback becomes money in L4; basis points keep it in integers.

## Consequences

- The rules, the levels and the use cases run on in-memory ports in unit tests.
- Spend-based levels move only once the wallet (L4) calls `LevelProgression::countSpend()`.
- The storage adapters of `CheckIns`, `Standings` and `LoyaltyRules`, the customer API route and the
  back-office screens are not part of this change (TD-07): nothing binds those ports yet. Since #42
  the adapters store them in MySQL and the customer checks in and reads their level through
  `/api/v1/me/followed-companies/{company}/check-ins` and `/level`; the back-office screens are L8's (#9).

---
type: doc
name: glossary
description: The vocabulary of the loyalty domain and the abbreviations allowed in code
category: glossary
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Glossary

Use these words in code, tests, logs and docs, with this meaning. A phase that introduces a concept
adds its row here in the same pull request.

## Domain

| Term | Meaning |
| --- | --- |
| **company** | A business on the platform (the tenant): its customers, levels, vouchers and club are its own. Never "client", "store" or "tenant" in code. |
| **plan** | What a company subscribes to on the platform (`Plan`: starter, growth, complete); it says which modules the company may enable and how many staff members it may have. |
| **subscription** | A company's plan and status together (`Subscription`). |
| **module** | A feature a company turns on (check-in, wallet, vouchers, club...). |
| **customer** | A person with an account in the app. Never "user" for them in the domain: "user" is the framework's word for whoever signs in. |
| **staff member** | A person who uses the back office (`StaffMember`): one account and one sign-in, whatever the companies they work for. |
| **assignment** | A staff member's place on one company's staff, with their role there (`Assignment`, the `company_staff` table); at most one per person and company. Never "membership", which is a customer's club subscription. |
| **staff** | A company's assignments (`CompanyStaff`); the plan limits how many, and at least one is an owner's: removing or demoting the last owner is refused. |
| **role** | What a staff member may do at one company, set by their assignment there (`Role`): an **owner** manages the staff (adds, removes and changes the roles of its members), an owner or a **manager** configures the modules, an **operator** serves customers. |
| **acting staff member** | The signed-in staff member at the company in the URL, through their assignment there (`ActingStaff`), the scope every back-office use case runs in. |
| **follow** | A customer's link to a company they visit (`Following`, the `company_customers` table; the resource `/v1/me/followed-companies/{company}`); a customer sees and earns only at companies they follow. |
| **one-time code** | The six digits sent to a phone to sign up or in (`IssuedCode`); kept only as a hash. Never "token" or "password". |
| **code challenge** | A code sent and not used yet, with its wrong guesses and expiry (`CodeChallenge`). |
| **code delivery** | What a sender needs to deliver a code besides its digits (`CodeDelivery`): the challenge's **reference**, a random name that tells nothing of the code and keys the gateway's `Idempotency-Key`, and the code's expiry. |
| **message-gateway** | The portfolio's multi-channel gateway that sends the codes by SMS (`GatewayOtpSender`); an external service, never part of the domain. |
| **profile** | What a customer tells about themselves, all optional: name, birth date, document (`CustomerProfile`). |
| **document** | A customer's CPF, the Brazilian taxpayer number (`Document`). |
| **session** | A device signed in to the app, with its token (`CustomerSession`, `AccessTokens`). |
| **anonymise** | Erase a deleted account's personal data and keep its row, so its history still adds up. Never "delete" for the row. |
| **check-in** | A customer's recorded visit to a company (`CheckIn`); pending until a staff member confirms it when the company asks for that, and counted only once confirmed. |
| **visit** | What a customer sends to check in: who, where and when (`Visit`), before the rules decide on it. |
| **check-in rules** | A company's rules against abuse of check-ins (`CheckInRules`): the cooldown, the confirmation and the location policy. |
| **cooldown** | How long a customer waits between two check-ins at the same company. |
| **geofence** | The circle around a company's premises a check-in must be sent from (`Geofence`), one location policy (`LocationPolicy`). |
| **level** | A rank a customer reaches at a company once their standing meets its threshold (`Level`); it sets the cashback percentage. Computed, never stored. |
| **level basis** | What a company's level thresholds count (`LevelBasis`): confirmed check-ins, or cents spent. |
| **standing** | A customer's progress at one company (`Standing`): confirmed check-ins and spend, from which the level is computed. |
| **domain event** | Something that happened in the domain that later phases react to (`DomainEvent`): `CheckInRecorded`, `LevelReached`. |
| **cashback** | The share of a purchase credited back to the customer's wallet; a rate in basis points (`CashbackRate`, 250 = 2.5%), applied rounding down to the cent. |
| **purchase** | What a customer bought at a company, recorded by a staff member at the counter (`Purchase`): the customer, the amount paid and the purchase reference. Never "order", "sale" or "transaction". |
| **purchase reference** | The company's own receipt or order number for a purchase (`PurchaseReference`), unique at the company: the same reference is credited once. |
| **wallet** | A customer's balance at one company, the sum of its ledger; the `wallets` row holds no balance and is the lock its movements take. |
| **ledger entry** | One movement of a wallet (`LedgerEntry`), never changed or removed after it is written; a correction is a new entry. |
| **entry kind** | What a ledger entry does to the balance (`EntryKind`): a **credit** adds to it; a **debit** (balance spent), an **expiry** (balance that ran out) and a **reversal** (a credit taken back) take from it. |
| **voucher** | A benefit a company grants, redeemed once at the counter. |
| **promotional code** | A code a customer types to receive a voucher. |
| **membership** | A customer's paid subscription to a company's club, with its benefits. |
| **redeem** | Spend a voucher or wallet balance at the counter. |

## Abbreviations

Allowed in identifiers: `id`, `url`, `sms`, `otp` (one-time password), `json`. Anything else is
spelled out.

# 0008. A wallet is an append-only ledger whose balance is its sum, locked by a wallet row and credited once per purchase reference

- Status: accepted
- Date: 2026-12-16
- Issue: [#79](https://github.com/NicollasFrazao/loyalty-platform/issues/79), part of [#5](https://github.com/NicollasFrazao/loyalty-platform/issues/5)

## Context

A customer earns cashback at a company each time a staff member records a purchase: the rate of the
customer's level ([ADR 0004](0004-check-in-and-levels.md)) times what they paid. The money sits in a
wallet per customer and company, and later phases spend it, let it expire, and take back the
cashback of a cancelled purchase. The platform's principle is that money is never a mutable column:
every movement has to stay auditable ([security.md](../security.md)).

At the counter, the staff member's form can be sent twice: a double click, a slow network, a retry
after an error. A second submit must not credit twice, nor count the spend twice. The same purchase
can also be sent from two browsers at once. Purchases of one customer at one company move both their
wallet and their standing, which a check-in also moves, so the locks the two paths take must not
wait for each other in opposite orders.

## Decision

- **The domain** (`app/Domain/Wallet/`):
  - `Purchase` (company, customer, `PurchaseReference`, amount in `Money`, at least one cent) and
    `PurchaseReference`, the company's own receipt or order number: 1 to 64 visible ASCII characters
    without spaces, case-sensitive;
  - `NewLedgerEntry` (an `EntryKind`, an amount, the purchase, the moment) and `LedgerEntry` (one
    with its `WalletEntryId`); `EntryKind` is `credit`, which adds to the balance, or `debit`,
    `expiry` and `reversal`, which take from it;
  - the `WalletLedger` port: `hold`, `balanceOf`, `creditFor` (the company's entry for a reference)
    and `append`; the errors `InvalidPurchase` and `PurchaseReferenceReused`.
- **The ledger is append-only.** `wallet_entries` gets one row per movement and none is ever
  updated or deleted: `EloquentWalletLedger` only inserts, and `WalletEntryRecord` throws on an
  update or a delete. A correction is a new entry. The ledger's foreign keys restrict deletes, so a
  company or a customer with a ledger cannot be deleted (customers are anonymised instead,
  [ADR 0003](0003-customers.md)).
- **The balance is the sum of the ledger.** Each row stores a signed `amount_cents` (positive for a
  credit, negative for the other kinds), and `balanceOf` is `SUM(amount_cents)`. No balance is
  stored anywhere.
- **The wallet row is the lock.** `wallets` has one row per customer and company and no balance; it
  exists to be locked. `WalletLedger::hold()` creates it when missing (`INSERT IGNORE`) and locks it
  (`SELECT ... FOR UPDATE`) until the transaction ends.
- **Lock order: the wallet, then the standing.** `CreditCashback` holds the wallet and then the
  standing (`LevelProgression::hold()`); every later path that holds both does the same. A check-in
  holds only the standing, so it can wait for a purchase but never the other way round.
- **Reads at `READ COMMITTED`.** The MySQL connection sets `isolation_level` to `READ COMMITTED`
  (`config/database.php`). A purchase reads (the customer by phone, the following) before it can
  hold the wallet; under `REPEATABLE READ` the reads after the lock would answer from that first
  read's snapshot and miss the purchase that held the wallet before, losing its spend. At
  `READ COMMITTED` every read sees what has committed, and locking a missing row takes no gap lock.
- **Idempotency by purchase reference.** `wallet_entries` has a unique key on
  `(company_id, purchase_reference)`. Under the wallet's lock, `CreditCashback` looks the reference
  up (`creditFor`): the same purchase sent again returns its first entry and credits and counts
  nothing; another customer or amount under the reference is refused with `PurchaseReferenceReused`.
  The unique key refuses the second of two purchases under one reference for two different customers,
  whose wallets do not share a lock. A purchase below every level still appends a credit of zero, so
  its reference is recorded.
- **The credit uses the level before the purchase.** `CreditCashback` reads the cashback of the
  customer's level (`LevelProgression::cashbackOf()`), appends the credit, and only then counts the
  purchase as spend (`LevelProgression::countSpend()`): a purchase that lifts the customer to a
  higher level earns at the old rate, and the next one at the new rate.
- **Rounding down.** `CashbackRate::applyTo(Money)` is `floor(amount × basis points / 10 000)`,
  computed in integers so it never overflows; a fraction of a cent is never credited.
- **The back office** records a purchase at `POST /back-office/companies/{company}/purchases`, behind
  `acting` and `module:cashback`, for every role, answering `303` ([ADR 0006](0006-back-office-html-routes.md));
  `PurchaseGate` refuses a suspended company, cashback off, an unknown phone and a customer who does
  not follow the company. The controller runs the use case in one transaction.

## Alternatives considered

- **A balance column, updated with each entry.** Cheap to read, but it is the mutable money column
  the platform refuses, and it can disagree with the ledger. A sum over one customer's entries at
  one company is small, and an index on `(wallet_id, id)` serves it.
- **Locking the standing alone.** It already serialises a customer's check-ins, but debits (L4b)
  move the wallet without moving the standing; a lock of the wallet's own keeps the wallet's rules
  in the wallet.
- **Locking reads (`FOR UPDATE`, `FOR SHARE`) instead of `READ COMMITTED`.** A locking read sees the
  latest rows, but on a reference not used yet it takes a gap lock, which blocks, and can deadlock,
  two purchases under different references at the same company.
- **An `Idempotency-Key` header.** It needs a store of keys and responses, and a staff member's form
  has no stable key to send; the company's purchase reference already names the purchase.
- **Database triggers that refuse `UPDATE` and `DELETE`.** With binary logging on, creating a trigger
  needs a privilege the application's MySQL user does not have; the refusal lives in the adapter and
  the model (TD-19).
- **Rounding to the nearest cent.** Half a cent would sometimes be credited that the company never
  priced in; rounding down never pays more than the rate.

## Consequences

- The ledger, the use case and the rules run on in-memory adapters in unit tests
  (`InMemoryWalletLedger`, `WalletKit`); the Eloquent adapter passes the same contract on MySQL, and
  `ConcurrentPurchasesTest` shows a second submit waiting for the first on two connections.
- Every later movement of a wallet (a debit, an expiry, a reversal) is a new `EntryKind` row in the
  same table, holds the wallet first, and keeps the balance at zero or more.
- `LevelReached` is published inside the purchase's transaction, as a check-in's is (TD-10).
- Nothing outside the adapter and the model stops a raw SQL `UPDATE` of an entry (TD-19).

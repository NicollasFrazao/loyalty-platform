# Architecture decision records

One file per decision that shaped the code and would be expensive to reverse. Each says what was
decided, what else was considered, and what it costs. A superseded record stays, marked as such.

New records copy [TEMPLATE.md](TEMPLATE.md), take the next number, and add their row here in the
same pull request.

| # | Decision | Status |
| --- | --- | --- |
| [0001](0001-layered-architecture.md) | Layered architecture: Domain, Application, Infrastructure, Http, enforced by Deptrac | Accepted |
| [0002](0002-tenancy.md) | Tenancy by construction: the acting staff member is the scope, and every company query takes the company | Accepted, amended by 0007 |
| [0003](0003-customers.md) | Customers sign in by phone with a one-time code, and the API acts only on the token's customer | Accepted, amended by 0009 |
| [0004](0004-check-in-and-levels.md) | Check-ins pass a company's anti-abuse rules, and levels are computed from a standing, never stored | Accepted |
| [0005](0005-rest-conventions-in-the-customer-api.md) | The customer API follows the REST conventions: problem details, request ids, IETF rate-limit headers, conditional merge-patch and cursors | Accepted |
| [0006](0006-back-office-html-routes.md) | The back office keeps Laravel's session routes, and its successful forms redirect with 303 | Accepted |
| [0007](0007-staff-in-several-companies.md) | A staff member is a person with an assignment per company, and the company is in every back-office URL | Accepted |
| [0008](0008-wallet-ledger.md) | A wallet is an append-only ledger whose balance is its sum, locked by a wallet row and credited once per purchase reference | Accepted |
| [0009](0009-sign-in-codes-through-message-gateway.md) | Sign-in codes go out by SMS through message-gateway, sent before their challenge is kept | Accepted |

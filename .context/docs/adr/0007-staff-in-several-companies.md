# 0007. A staff member is a person with an assignment per company, and the company is in every back-office URL

- Status: accepted
- Date: 2026-12-10
- Issue: [#73](https://github.com/NicollasFrazao/loyalty-platform/issues/73), part of [#58](https://github.com/NicollasFrazao/loyalty-platform/issues/58)
- Amends: [ADR 0002](0002-tenancy.md)

## Context

[ADR 0002](0002-tenancy.md) tied each staff member to one company: `users.company_id` and
`users.role`, one row per company a person works for. A person who works for two companies (a
manager who also owns a café, an accountant who serves several) needed two accounts, two emails and
two sign-ins, and the email's unique index refused the second account outright.

Once a person can work for several companies, the session no longer says which one a request is
for. Something in each request has to say it, and something has to check it.

The glossary already uses *membership* for a customer's paid club subscription, so the link between
a staff member and a company needs another word.

## Decision

- **The domain** (`app/Domain/Tenancy/`):
  - `StaffMember` is the person: an id and a `StaffProfile` (name, email). It has no company and no
    role. One account, one password, one sign-in.
  - `Assignment` links a `StaffMember` to a `CompanyId` with a `Role`; a person has at most one per
    company.
  - `CompanyStaff` is a company's assignments, with the rules that look at the whole staff:
    `ensureRoomFor(Plan)` (`StaffLimitReached`, the limit counted per company) and
    `ensureOwnerRemainsWithout(StaffMemberId)` (`NotAllowed::leavingNoOwner()`).
  - `StaffRepository` speaks in assignments: `forCompany`, `get(company, member)`,
    `assignmentsOf(member)`, `add` (a new account and its first assignment, at once), `assign`
    (`AlreadyOnStaff`) and `remove` (the assignment only; the account and its other assignments stay).
- **Persistence:** `company_staff` (`company_id`, `user_id`, `role`, timestamps, unique on the pair,
  both foreign keys cascading). Its migration copies `users.company_id` and `users.role` into it and
  then drops the two columns. Accounts stay in the framework's `users`, so the session guard is
  unchanged.
- **The company is in the URL.** Every back-office route that acts on a company sits under
  `/back-office/companies/{company}`. The `acting` middleware (`IdentifyActingStaff`) builds the
  `ActingStaff` from the session's member and that `{company}` through `IdentifyStaff`, and answers
  **404** when no assignment links them, exactly as for a company that does not exist. It then
  removes `company` from the route's parameters, so no controller reads it by itself.
  `BackOfficeServiceProvider` binds `ActingStaff` to a refusal everywhere else.
- **`ActingStaff` is an assignment and its company.** Its role checks read the assignment, so the
  same person is an operator at one company and an owner at another.
- **`GET /back-office`** lists the person's companies (`ListCompanies`). When there is exactly one, it
  answers `303` to that company's page.
- **Adding someone whose email already has an account assigns that account.** The form's name and
  password are not used and the person keeps their own. Adding someone already on the company's
  staff is refused (`AlreadyOnStaff`). `EmailTaken` remains only for an account that appeared between
  the lookup and the insert.
- **Removing takes away the assignment.** The last owner cannot be removed. `SignIn` refuses a
  person who has no assignment left, with the same answer as a wrong password.
- Sign-in and sign-out are unchanged ([ADR 0006](0006-back-office-html-routes.md)).

## Alternatives considered

- **The current company in the session** (a "switch company" action). The URL would stay as it was,
  but the session becomes state that every request depends on and no request shows. A second tab on
  another company silently changes what the first tab's forms act on. A bookmark or a link to a
  company's page cannot name the company. The check still has to run on every request, since an
  assignment can be removed while the session lives. With the company in the URL, each request
  carries its own scope, and one middleware checks it for the whole group.
- **Asking for the company in every form** (a hidden `company_id`). It is the same check as the URL,
  but spread over every form and easy to forget on one.
- **A new password for an existing account added to a second company.** The person would have two
  passwords for one sign-in, or the second company's owner would overwrite the password the person
  uses at the first one. An owner would then control another company's access to its own staff
  member. Linking the existing account leaves the password to its owner.
- **Refusing an email that already has an account** (the old `EmailTaken`). It keeps one account
  per company, which is the problem this record solves.
- **Keeping `users.company_id` as the "main" company.** Two sources of truth for the same link, and
  every query would have to know which one to read.

## Consequences

- [ADR 0002](0002-tenancy.md)'s rule holds with a different source: a use case still runs only
  inside an `ActingStaff`. That `ActingStaff` is now built from the session and the URL, after the
  assignment is checked, instead of from the session alone.
- A new back-office route that acts on a company goes inside the `acting` group. Outside it,
  resolving `ActingStaff` fails, so a route cannot act on a company without the check.
  `module:<name>` comes after `acting`.
- [api-conventions.md](../api-conventions.md)'s "the tenant comes from the credential, never from the
  URL" no longer holds for the back office. [ADR 0006](0006-back-office-html-routes.md) lists this
  among its exceptions. The customer API is unchanged.
- An owner can add any existing account to their company by its email, which tells the owner that an
  account exists. The old `EmailTaken` message told them the same.
- Two owners who remove each other at the same moment can both pass the owner check, because each
  one reads the staff before the other's removal commits: TD-18 in [tech-debt.md](../tech-debt.md).
- Changing a role (`ChangeStaffRole`, `PATCH /back-office/companies/{company}/staff/{member}`,
  issue [#74](https://github.com/NicollasFrazao/loyalty-platform/issues/74)) changes the assignment
  at the company in the URL only: the person's roles at their other companies stay. Only owners may
  change a role, and `CompanyStaff::ensureOwnerRemainsAs(StaffMemberId, Role)` refuses with
  `NotAllowed::leavingNoOwner()` a change that would leave the company without an owner, an owner
  demoting themselves included. The refusal answers `403`, as the removal of the last owner does;
  a role the form does not offer is a form error. TD-18 covers two owners demoting each other at
  the same moment, as it covers two removals.
- The migration's `down()` puts back each person's first assignment, with nullable columns, and drops
  the others.

---
type: doc
name: development-conventions
description: Normative conventions — quality gate, layer rules, doc comments, readability, commits, branches, PRs, language
category: workflow
generated: 2026-11-25
status: filled
scaffoldVersion: "2.0.0"
---

# Development conventions

What is mandatory when changing this repository. Setup and step-by-step recipes are in
[development-workflow.md](development-workflow.md); this file holds only what must hold without
anything prompting it, written as commands.

## Quality gate

**Before every push, run the gate** (`make up` first; PHP runs in the container):

```bash
make gate
```

It runs, one after the other, exactly the CI jobs:

| CI job | Command | Catches |
| --- | --- | --- |
| `pint` | `composer lint:pint` | formatting (Laravel preset + strict types, strict comparison) |
| `phpcs` | `composer lint:phpcs` | missing or malformed doc comments, a summary that is not a sentence, nesting, multi-line conditions, commented-out code, a `TODO` without an issue number |
| `phpstan` | `composer analyse:phpstan` | Larastan at `max` + strict rules, cognitive complexity, dead code |
| `phpmd` | `composer analyse:phpmd` | unused code, size and complexity limits, more than 4 parameters |
| `magic-numbers` | `composer analyse:magic-numbers` | numeric literals in `app/` and `routes/` |
| `rector` | `composer analyse:rector` | any change Rector would make (dead code, PHP 8.4 idioms, types) |
| `deptrac` | `composer check:architecture` | a dependency that breaks the layer rules |
| `unused` | `composer check:unused` | Composer packages nothing uses |
| `test` | `composer test:coverage` | failing tests, line coverage of `app/` under 80% |
| `audit` | `composer audit` | Composer packages with known vulnerabilities |
| `context` | `composer check:context` | an agent surface that is not a copy of the context index |
| `eslint` | `npm run lint` | JavaScript lint, Sonar rules included, `--max-warnings 0` |
| `knip` | `npm run check:unused` | unused JavaScript files, exports and npm dependencies |
| `npm-audit` | `npm run audit` | runtime npm packages (`dependencies`) with known high or critical vulnerabilities |
| `docker` | `docker compose up --wait` + `curl` | the stack does not start or the welcome page does not answer |
| `commitlint` | (pull requests only) | a commit that is not a Conventional Commit |

Every one of them is a required check on `master`. A green local gate means a green CI.

- Run heavy commands **one at a time**: PHPStan and the coverage run each take hundreds of MB.
- The `pre-commit` hook runs Pint, PHP_CodeSniffer and ESLint on the staged files, and `commit-msg`
  runs commitlint. They are a fast first filter, not the gate.
- **A rule is fixed in the code, never silenced.** No `@phpstan-ignore`, `phpcs:ignore`,
  `@SuppressWarnings`, baseline file or `eslint-disable` without a comment on the same line saying
  why the rule does not apply there, and the reviewer has to agree. No file-level or blanket
  disables, and no new entries in the tools' exclude lists without saying why in the config.

## Layer rules

Enforced by Deptrac (`deptrac.yaml`). The reasoning is in [architecture.md](architecture.md) and
[ADR 0001](adr/0001-layered-architecture.md).

- `app/Domain` depends on **nothing** outside `app/Domain`: no Laravel, no Carbon, no other layer.
  PHP's own classes (`DateTimeImmutable`, `InvalidArgumentException`) are allowed. A rule that needs
  I/O is not a domain rule.
- `app/Application` depends only on `app/Domain`. It reaches storage through the repository
  interfaces declared in `Domain`.
- `app/Http` and `app/Infrastructure` never depend on each other. They meet in the service
  providers of `app/Providers/`, the composition root.
- Eloquent models live in `app/Infrastructure/Persistence/` and never cross into `Domain` or
  `Application`: a repository maps them to domain objects.
- A new Composer package used from `app/` is added to the `Vendor` layer in `deptrac.yaml` in the
  same change; otherwise Deptrac reports it as uncovered and fails.

## Doc comments

A doc comment is written for the caller, who reads it in the editor without opening the file. It
says what the symbol does for them and what can go wrong; the code already says how.

Enforced by PHP_CodeSniffer (`phpcs.xml.dist`: PEAR class and function comment sniffs, Generic doc
comment, the Slevomat commenting sniffs and the local sniffs in `phpcs/Loyalty/`) and PHPStan.

- **Every class, interface, trait and enum, and every public method, has a doc comment.**
  Constructors are exempt; document their parameters with `@param` when the type does not say
  enough. Properties and constants that carry a doc comment follow the same summary rules.
- **The summary is one complete sentence**: a capital first letter
  (`Generic.Commenting.DocComment.ShortNotCapital`) and a full stop at the end (local sniff
  `Loyalty.Commenting.SummarySentence`). A method's summary starts with a verb in the third person
  ("Reserves the amount…", "Returns…"); a type's or a constant's is a noun phrase ("A reservation
  that…"). It does not repeat the name: `/** The user id. */` on `$userId` says nothing.
- `@param` and `@return` only when they add something the type does not say (units, ranges, what
  `null` means, array shapes and generics Larastan needs). When present, `@param` has a description.
- **`@throws` for every exception the application defines that the method throws or lets escape**,
  with "when ...": `@throws SourceMissing when the index does not exist.` PHPStan treats them as
  checked exceptions (`exceptions.checkedExceptionRegexes: ['#^App\\#']`,
  `missingCheckedExceptionInThrows`, `tooWideThrowType`), so a missing or too wide `@throws` fails
  the gate.
- Tag groups, separated by one blank line, in this order: generics (`@template`, `@extends`,
  `@implements`, `@use`), then `@property` / `@method`, then `@var` / `@param` / `@return`, then
  `@throws`, then `@see` / `@example` / `@deprecated`. One blank line after the summary. No
  `@author`, `@package`, `@category`, `@version`, `@copyright` or `@license`
  (`SlevomatCodingStandard.Commenting.ForbiddenAnnotations`): git and the LICENSE file say it.
- Private and protected code needs no doc comment. When it carries a comment, the comment says why.
- Comments explain **why**, not what. No commented-out code
  (`Squiz.PHP.CommentedOutCode`).
- **`TODO` and `FIXME` name their issue**: `TODO(#12): ...`
  (local sniff `Loyalty.Commenting.TodoWithIssue`).
  Deferred work without an issue is invisible to planning; larger gaps go to
  [tech-debt.md](tech-debt.md) with their number.

## Readability rules

Enforced by the tools named in each line, at error level:

- Cognitive complexity at most **15** per method (`tomasvotruba/cognitive-complexity` in PHPStan,
  `sonarjs/cognitive-complexity` in ESLint). Cyclomatic complexity at most 10 (PHPMD).
- Nesting at most **3** (`Generic.Metrics.NestingLevel`, ESLint `max-depth`).
- At most **4** parameters (PHPMD `ExcessiveParameterList`, ESLint `max-params`); beyond that, take
  a DTO.
- One statement per line (`Generic.Formatting.DisallowMultipleStatements`). A condition with `&&` /
  `||` puts each operand on its own line with the operator leading
  (`SlevomatCodingStandard.ControlStructures.RequireMultiLineCondition`). Blank lines around
  multi-line blocks and before `return`, `throw`, `continue` and `break` (Slevomat block and jump
  spacing). Early exit instead of `else` (`EarlyExit`, PHPMD `ElseExpression`).
- No magic numbers in `app/` and `routes/` (`phpmnd`): name them as constants
  (`PREVIEW_LENGTH = 96`). Tests, migrations and config are exempt: there the literal is the
  readable form.
- No unused code: imports, variables, parameters, private members (PHPMD, Slevomat), public methods,
  constants and properties nothing calls (`shipmonk/dead-code-detector`), unused packages
  (`composer-unused`, `knip`). Remove it; do not keep it "for later".
- Strict types in every file (`declare(strict_types=1)`, Pint and Slevomat), strict comparisons
  (`===`), native type declarations wherever PHP has them.

## Naming

- Intention-revealing names in the domain vocabulary of [glossary.md](glossary.md): `Company`,
  `Customer`, `CheckIn`, `LedgerEntry`, `Voucher` — and the words it says to avoid (`Client`,
  `Tenant`, `User` for a customer).
- No abbreviations except those in the glossary.
- Booleans read as predicates: `isActive`, `canRedeem`, `hasExpired`.
- Exceptions are named for what went wrong, without an `Exception` suffix: `SourceMissing`,
  `VoucherAlreadyRedeemed`.

## Language

Everything is in English: identifiers, comments, log messages, exception messages, documentation,
commit messages, PR and issue text.

## Branches, commits and pull requests

- `master` is the default branch and is never pushed to directly. Branch prefixes: `feat/`, `fix/`,
  `docs/`, `refactor/`, `chore/`, `test/`, `ci/`.
- Commits follow **Conventional Commits** (`type(scope): description`, lower-case description),
  checked by commitlint in the `commit-msg` hook and, for every commit of a pull request, in CI.
- **The commit type is the version.** `feat` → minor; `fix`, `perf`, `refactor` → patch; a `!` after
  the type or a `BREAKING CHANGE:` footer → major; `docs`, `test`, `build`, `ci`, `chore`, `style` →
  no release.
- Small pull requests, one concern each. Pull requests are squash-merged; the PR title becomes the
  commit, so it follows Conventional Commits too. The PR template asks for the what and why, the
  issue, the verification **as results** ("18/18 tests, coverage 100%"), and the risks.
- Link the issue with an English closing keyword (`Closes #12`, `Fixes #12`); anything else does not
  link, silently.

## Issues, pull requests and the board

- **The issue comes first.** Work starts from an issue on the board, in English, with a checklist of
  what "done" means; the pull request closes it (`Closes #N`) and does what the checklist says, no
  more. Every issue and pull request is assigned to its owner, so the board shows whose each card is.
- A large piece of work is an umbrella issue with **sub-issues**, one per pull request; each pull
  request closes its sub-issue, and the umbrella closes with the last one. The phases of
  [project-overview.md](project-overview.md) (L0 to L9, #1 to #10) are built this way.
- **Stacked pull requests** (one built on another's branch) open as drafts against `master`, with a
  first line naming the pull request they sit on. When that one merges, bring `master` into the
  branch with a merge (no force-push), remove the line, and mark it ready.
- Before merging, every CI job is green and **no review thread is left unresolved**; count them in
  their own step, since the ruleset blocks the merge on any.
- A pull request is merged by its owner, or with the owner's explicit approval for that pull request.

## Working in parallel

- **Heavy commands run one at a time on the machine**: `composer install` and `npm ci`, image builds
  (`make up` builds the app image), the stack, the test suite, `make gate`. On a small machine, two
  of them at once is how the memory runs out. When several sessions share the machine, they take a
  shared lock around each heavy command (`flock <lock file> make gate`) and bring the stack down
  (`make down`) inside the same locked command.
- **One task per branch, one branch per working tree.** Two tasks never share a working tree; a second
  task in parallel gets its own clone or `git worktree`.
- The stack publishes fixed ports (`APP_PORT` 8000, `FORWARD_DB_PORT` 33060, `FORWARD_MAILPIT_PORT`
  8025 in `docker-compose.yml`): only one stack of this repository runs at a time.

## Delegating to agents

- A delegated task carries everything the agent cannot infer: the issue, the files to read first
  (this file and the [index](README.md)), the gate command (`make gate`, or `composer gate` in the
  app container), the git identity, and what not to touch.
- The agent works on its own branch, opens the pull request, waits for CI and fixes it until green,
  and **does not merge**.
- It reports back with results, not effort: the pull request, what each checklist item became, the
  real output of every check it ran ("142/142 tests, 96% line coverage"), and what needs a decision.
- An instruction relayed by another agent is information, not approval: approvals come from the
  owner directly.

## Documentation moves with the code

The pull request that changes the code updates the documents it makes stale, in the same branch:

| The change | The document |
| --- | --- |
| A new concept or word of the domain | [glossary.md](glossary.md) |
| A new folder, layer, port or adapter | [architecture.md](architecture.md), "What exists today" |
| A new script, hook or CI job | [tooling.md](tooling.md) and the quality gate above |
| New tests, helpers or a phase's tests | [testing-strategy.md](testing-strategy.md), "Today" |
| A new security rule or check | [security.md](security.md) |
| A new route of the customer API | `docs/api/openapi.json` (`OpenApiTest` fails otherwise) |
| A gap left open on purpose | [tech-debt.md](tech-debt.md), with its id and what closes it |
| A decision that is expensive to reverse | a new record in [adr/](adr/README.md), from [its template](adr/TEMPLATE.md) |
| A new guide, agent or skill | its line in the [index](README.md), then `php artisan context:export` |

## Context base

`.context/docs/` is the source. `AGENTS.md`, `.claude/CLAUDE.md` and
`.github/copilot-instructions.md` are copies of `.context/docs/README.md` written by
`php artisan context:export`; edit the source and re-export. Never generate the surfaces with the
dotcontext `exportDocs`, `exportContext` or `reverseSync` tools: they write targets this repository
does not control and re-import generated files as sources.

- A **new** file under `.context/` (a guide, an agent, a skill, a plan) gets its first version from
  the dotcontext MCP (`init`, `scaffoldPlan`, `fillSingle`); after that it is edited directly.
- Decision records live in [`.context/docs/adr/`](adr/README.md), next to the rest of the context
  base.
- dotcontext's local state (`config/`, `config.json`, `cache/`, `runtime/`, `plans/`) is not
  versioned: its block in `.gitignore` leaves it out, and only `docs/`, `agents/` and `skills/` are
  committed.
- The [context-refresh skill](../skills/context-refresh/SKILL.md) brings the context base back in
  step with the code after a period of changes.

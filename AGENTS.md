# AGENTS.md

## What this repo is — and isn't

Documentation-only at this stage: no `composer.json`, no `src/`, no test runner, no Docker.
Do not invent commands (`composer test`, `bin/phpunit`, …) or assume a Symfony app exists.
The application scaffold is the next phase; when it lands, record the real commands here.

## Target stack

Symfony 7.4 · PHP ≥ 8.2 · MySQL 8 · Doctrine ORM 3 (**attributes only**, **migrations
only** — never `doctrine:schema:update`) · Twig + Stimulus · Leaflet/OpenStreetMap ·
PHPUnit · DoctrineFixturesBundle · EasyAdmin 4.

## Source of truth

| File | Scope |
|---|---|
| `docs/ERD.md` | physical schema, indexes, SQL queries |
| `docs/MODELE.md` | domain model and invariants |
| `docs/DECISIONS.md` | dated decisions |

Docs outrank code. If code must deviate, **add a new dated decision first** — never edit a
doc silently and never let code and docs drift apart.

## Hard rules for the code

1. **One booking path.** Every booking goes through a single `BookingService`. No controller,
   command, admin action or fixture inserts a `Booking` directly.
2. **Lock first.** The first statement of the booking transaction is `SELECT … FOR UPDATE`
   on the `trip` row, with **no Doctrine load before it**.
3. **`Booking.status` is `confirmed | cancelled` only.** Reintroducing `pending` re-opens
   the overbooking hole: such a row is excluded from the availability query.
4. **Occupancy is per segment**, computed from `confirmed` bookings over
   `[from_position, to_position)`.
5. **A booking is 1–4 seats**, one contiguous segment range, all-or-nothing.
6. **No floats for money.** `DECIMAL` in the database, integer cents in PHP comparisons.
7. **UTC storage**, rendered in `Africa/Casablanca`.
8. **OSRM at preview/creation only**; never at booking time or page render. The map
   reads the stored geometry.
9. **Nominatim**: custom `User-Agent`, ≤ 1 request/second, cached.
10. **One cancellation path.** Passenger, driver and admin cancellations all go through a
    single service that computes the refund from the boarding stop's `scheduled_at`.
    The tier boundaries are tested: exactly 24 h, exactly 2 h, and just either side.
11. **Real concurrency test.** The suite includes a genuine race (two DB connections or two
    processes, exactly one free seat, exactly one booking succeeds) in addition to the
    simulated interleaving test.
12. **No self-booking.** A driver cannot book their own trip, and an admin account cannot
    book.
13. **`md/` is gitignored on purpose** (challenge material). Don't add it, don't un-ignore
    it.

## Keeping docs in sync

- **`docs/DECISIONS.md` is not editable without explicit human approval.** It is the
  functional log: only the decisions that define **how the platform should behave**,
  kept lean. The agent must not edit, delete, or expand it on its own; propose a
  change and wait for approval. New entries are appended (numbered IDs are never
  renumbered, even after cleanups leave gaps).

- Never edit or delete an existing `D-xx` body. Append a new entry and add
  `*Amendé par D-xx (...)*` to the old one.
- Continue the numbering. IDs are referenced across all three docs — never renumber.
- Every change gets a dated row in section 10: `| 01/12/2026 | … |`.
- **No priority codes.** `P0/P1/P2` were deliberately removed; priorities use
  *Requis / Souhaitable / Optionnel*.
- Section 9 answers the brief's five questions and must stay consistent with the decisions.
- The search alias `seats_available` is identical in `ERD.md` and `MODELE.md` — keep it so.

## Workflow

- **TDD is the development process.** For every task: write the failing test first
  (red), then the minimal implementation to make it pass (green), then refactor if
  needed. A service, guard or rule from the docs is never implemented without a test
  that pins its behavior first.
- Small tasks. Write or update tests before or with the code. Run the suite before declaring
  a task done.
- **No cross-reference noise.** Decision IDs (`D-xx`), phase names and task lists stay in
  the docs (`docs/DECISIONS.md`) and the local plan. Never cite them in code, code
  comments, or `AGENTS.md` — and never in commit messages.
- **No comments in code.** Names, types and structure should carry the meaning. Add a
  comment only when the code genuinely cannot be understood without one (a non-obvious
  workaround, a subtle invariant, or documenting *why* something is deliberately absent).
  Never leave narration, "what" comments, or commented-out code.
- One commit per task (a task may touch several files, e.g. entity + migration + test).
  Messages are small, focused, and **in English**, imperative (e.g.
  `feat: add booking service with for update lock as first statement`). No AI-marking
  requirement in commit messages.
- Docs stay in French; **commit messages are in English**.
- Never amend, rebase, reset, squash or force-push. Fix mistakes with a new commit.
- Never write secrets in any file. Only `.env.example` is committed, with placeholder values.
- Do not push unless asked. The human pushes.

## Tooling — skills and subagents

The repo ships project-local skills in `.opencode/skills/` and global subagents.
Use the ones below when their situation occurs; don't force the others.

**Skills (per implementation phase, see local plan):**

| When | Skills |
|---|---|
| Phase 0 — setup | `docker` (compose: PHP-FPM + MySQL), `phpstan`, `lint` |
| Phase 1 — data model | `entity-new` (attributes only), `migration` (migrations only, never `schema:update`), `fixture-new` |
| Phase 2 — booking rules | `service-new`, `test` / `test-new` (TDD: failing test first), `plan` |
| Phase 3 — concurrency tests | `test`, `test-new` (boundary tests, two-connection race) |
| Phase 4 — pages | `controller-new`, `form-new`, `page-new`, `twig`, `component-new` (Stimulus), `voter-new` (driver/admin ownership) |
| Phase 5 — admin pages | `crud` (EasyAdmin) |

**Quality gates before each commit:** `review` (staged diff), `security` (OWASP), `phpstan`
(never `@phpstan-ignore`, never lower the level), `deprecations` before `finish`.

**Debugging:** `debug` on any unexpected failure; `performance` if a page gets slow
(N+1, Doctrine hydration).

**Do NOT use in this project:** `api-*` (this is a classic web app, not an API),
`messenger-*`, `event-new` (no async, no cron — scheduled tasks are forbidden by design),
`ddev-setup` and `deploy` (Docker Compose only, no production), `upgrade` (greenfield,
pinned stack).

**Subagents:**

| Agent | When |
|---|---|
| `php-reviewer` | After any PHP code change (mandatory for this stack) |
| `code-reviewer` | After each phase's feature commits, before phase merge |
| `security-reviewer` | Auth setup, booking/payment paths, admin back-office |
| `tdd-guide` | During phases 2–4 to enforce red-green-refactor per task |
| `build-error-resolver` | On any composer/console/test bootstrap failure |
| `performance-optimizer` | Search query (ERD §5) and map rendering, only if slow |
| `silent-failure-hunter` | On the OSRM/Nominatim clients (fallbacks must surface, not swallow) |

## Running the app and tests

- All DB-touching commands and the test suite run **inside the container**:
  `docker compose exec -e APP_ENV=dev app php bin/console …` and
  `docker compose exec app bin/phpunit`.
- The test suite uses a separate database via Doctrine's `dbname_suffix`
  (`covoiturage_test`); create it once with
  `docker compose exec app php bin/console doctrine:database:create --env=test`.
- The dev server inside the container is `php -S` (single-threaded): fine for pages,
  not a concurrency proof — the race test uses raw DB connections.

## End-of-phase validation (mandatory)

No phase is declared done until all of the following pass. Validation happens on the
phase branch **before** asking the human for approval to start the next one.

1. **Tests** — full `bin/phpunit` suite green, including the phase's new tests.
2. **Code review** — subagent `code-reviewer` on the full phase diff (`main`/previous phase → HEAD).
3. **PHP & Symfony review** — subagent `php-reviewer` on the same diff (PSR-12, Doctrine,
   Symfony conventions).
4. **Security review** — subagent `security-reviewer` after any phase touching auth,
   booking/payment, or admin; for other phases a quick pass is enough.
5. **Static analysis** — `phpstan` skill, level agreed in the repo, no suppressed errors.

CRITICAL and HIGH findings are fixed on the phase branch (new commits) and re-validated
before the phase is presented. MEDIUM findings are fixed when cheap; the rest are listed
in the phase log.

**After each phase, produce a phase log** (appended to `IMPL-PLAN.md` and summarized in
chat): every file added/modified with what it does, every commit, the validation results
(tests, reviews, static analysis), and any deviations from the docs.

## Priorities

Build the required scope first (levels 1 to 5 of the brief). Items marked *Optionnel* in
the docs only after the required ones are done and tested.

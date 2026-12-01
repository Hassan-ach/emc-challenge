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
| `docs/DECISIONS.md` | dated decisions `D-01 … D-32` |

Docs outrank code. If code must deviate, **add a new dated decision first** — never edit a
doc silently and never let code and docs drift apart.

## Hard rules for the code

1. **One booking path.** Every booking goes through a single `BookingService`. No controller,
   command, admin action or fixture inserts a `Booking` directly.
2. **Lock first.** The first statement of the booking transaction is `SELECT … FOR UPDATE`
   on the `trip` row, with **no Doctrine load before it** (D-31).
3. **`Booking.status` is `confirmed | cancelled` only.** Reintroducing `pending` re-opens
   the overbooking hole (D-30): such a row is excluded from the availability query.
4. **Occupancy is per segment**, computed from `confirmed` bookings over
   `[from_position, to_position)`.
5. **A booking is 1–4 seats**, one contiguous segment range, all-or-nothing.
6. **No floats for money.** `DECIMAL` in the database, integer cents in PHP comparisons.
7. **UTC storage**, rendered in `Africa/Casablanca`.
8. **OSRM at preview/creation only** (D-29); never at booking time or page render. The map
   reads the stored geometry (D-26).
9. **Nominatim**: custom `User-Agent`, ≤ 1 request/second, cached.
10. **One cancellation path.** Passenger, driver and admin cancellations all go through a
    single service that computes the refund from the boarding stop's `scheduled_at`, per
    D-28. The tier boundaries are tested: exactly 24 h, exactly 2 h, and just either side.
11. **Real concurrency test.** The suite includes a genuine race (two DB connections or two
    processes, exactly one free seat, exactly one booking succeeds) in addition to the
    simulated interleaving test (D-31).
12. **No self-booking.** A driver cannot book their own trip, and an admin account cannot
    book.
13. **`md/` is gitignored on purpose** (challenge material). Don't add it, don't un-ignore
    it.

## Keeping docs in sync

- Never edit or delete an existing `D-xx` body. Append a new entry and add
  `*Amendé par D-xx (...)*` to the old one.
- Continue the numbering (`D-33` is next). IDs are referenced across all three docs — never
  renumber.
- Every change gets a dated row in section 10: `| 01/12/2026 | … |`.
- **No priority codes.** `P0/P1/P2` were deliberately removed; D-32 uses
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
- One commit per task (a task may touch several files, e.g. entity + migration + test).
  Messages are small, focused, and **in English**, imperative (e.g.
  `feat: add booking service with for update lock as first statement`). No AI-marking
  requirement in commit messages.
- Docs stay in French; **commit messages are in English**.
- Never amend, rebase, reset, squash or force-push. Fix mistakes with a new commit.
- Never write secrets in any file. Only `.env.example` is committed, with placeholder values.
- Do not push unless asked. The human pushes.

## Priorities

Build the required scope first (levels 1 to 5 of the brief). Items marked *Optionnel* in D-32
only after the required ones are done and tested.

# Platform decisions

> **Functional only.** This file records the decisions that define how the platform
> must behave. It is edited only with the owner's approval: new decisions are appended
> at the end, and decisions are never silently rewritten.
> The domain model lives in [`MODELE.md`](./MODELE.md), the physical schema in
> [`ERD.md`](./ERD.md).

---

## Core product concept

A trip is an ordered list of cities; each consecutive pair forms a segment. A booking
occupies only the contiguous segments of its portion. Seats are counted **per
segment**: the same seat can be resold on successive portions — that is the core value
of the product.

## Trips

A trip is editable only while it has **no** bookings. From the first booking onward it
becomes immutable: the edit form disappears and only "Cancel trip" remains. A driver
who must change a trip **cancels** it (all bookings cancelled, all payments refunded in
full, seats released) and then **republishes**.

The administrator sets a price corridor per kilometer (min/max, in MAD). A trip whose
derived rate falls outside the corridor is **refused at publication**. Bounds are
inclusive and compared in integer cents. There is no platform commission. Changing the
corridor never affects existing trips.

The intermediate-stop times are estimates and are displayed as `≈ 13:30 (±15 min)`;
departure and arrival are displayed exactly. The display margin never influences any
logic: not search, not the booking deadline, not completion, not cancellations.

The server **proposes** the price: road distance (OSRM) × reference rate, rounded to
the MAD, pre-filling the trip form and still validated against the corridor. A preview
endpoint calls OSRM once for the stop chain (distance, per-segment km, geometry,
suggested price) and caches the result; creation reuses it. OSRM is called at preview
or creation time **only** — never at booking time or page render. If OSRM fails, the
fallback is haversine × 1.25: the trip is flagged `distance_estimated` and is still
published.

## Booking and concurrency

A booking is one account, **1 to 4 seats**, over **one contiguous range** of segments.
It stores the trip, boarding and drop-off positions, seat count, and a copied price.
There is no materialized segment-occupancy table: occupancy is always computed from
the bookings that cover each segment.

Booking rules:

- The only statuses are `confirmed` and `cancelled`. A booking is born `confirmed`
  with a `paid` payment **in the same transaction** (simulated payment). There is no
  `pending` state.
- A driver cannot book their own trip.
- Booking closes at the boarding time of the departure stop, not the trip's departure
  time — passengers can join at an intermediate stop after departure.
- A passenger cannot hold two active bookings that overlap on the same trip.
- Search shows the seats actually available for the requested portion
  (`seats_available = seats_offered − max(occupation)` over its segments); trips where
  that number is below 1 are hidden.

Concurrency: the `SELECT … FOR UPDATE` on the trip row is the **first statement** of
the booking transaction; nothing may be loaded through Doctrine before the lock. The
lock covers the trip row (a coarse lock, accepted). Availability is verified **per
segment** inside the transaction: if `occupation(segment) + requested > seats_offered`
on any segment, the transaction rolls back.

The test suite proves this at two levels: a **simulated interleaving** test at service
level, and a **real concurrency** race (two connections or two processes, exactly one
free seat, exactly one booking succeeds). Time-boundary rules are tested exactly at
24 h and 2 h.

## Cancellation and refunds

One single cancellation service computes refunds from the **boarding time** of the
departure stop.

Passenger cancellation is tiered: more than 24 h before boarding → 100 % refund;
between 2 h and 24 h → 50 %; at 2 h or less → 0 % (exactly 24 h → 50 %; exactly 2 h →
0 %). Cancelling releases exactly the segments of that booking.

Driver cancellation of a trip cancels all bookings with a 100 % refund and releases
all seats. Admin cancellation goes through the same service with the driver's rules.
The refunded amount is stored once and never recomputed; a zero refund leaves the
payment status `paid`.

## Completion and reviews

Two paths lead to "completed", whichever comes first: the **driver** marks the trip
completed (owner only, after departure time), or the trip is automatically completed
once arrival time plus a grace period (editable by the admin) has passed — evaluated
at read time, with **no scheduled tasks**. Never applied to cancelled trips.

Reviews are **mutual**: passenger and driver rate each other (1–5, optional comment).
One review per (booking, author) pair, enforced by a unique constraint. A review is
only possible for a confirmed booking on a completed trip. Profiles display the
average rating and review count.

## Accounts and back office

Cities are created **only by the administrator**; drivers cannot create them (silent
duplicates would break search).

`Admin` is not a customer: separate entity and table, a single firewall chaining both
identity providers, one login page. An administrator can never book a trip.

The back office (EasyAdmin) disables create/edit on trips and bookings; its "Cancel"
actions call the same domain services as the customer flow. Cities have a full CRUD;
reviews are delete-only.

## Fallback order under time pressure

Required scope (brief levels 1–5, tests, docs, Docker) always comes first. If time
runs out, drop in this order: 1. the display margin, 2. the price corridor, 3.
auto-completion, 4. the separate admin table. Every drop has a documented fallback and
breaks nothing required.

---

## Answers to the five open questions

**1. Can a seat freed at an intermediate stop be resold for the rest of the trip?**
Yes. Every segment is counted independently: occupancy is always computed per segment,
never over the whole trip. A booking for Agadir → Ouarzazate occupies segments 0–1; a
booking for Ouarzazate → Marrakech uses segment 2 and does not depend on the first.
That is what maximizes occupancy: one seat sold over three portions earns the sum of
the three portions.

**2. How is the price of a portion calculated?**
The driver enters one **total price per seat** for the full trip. The server
distributes it over the segments in proportion to their road distances
(`segment_price = total × segment_km / total_km`), the last segment absorbing the
rounding. The price of a portion is the **sum of the segments it covers**, and it is
**copied onto the booking**: later price or corridor changes never alter a sold ticket.

**3. What happens when the driver changes a time or removes a stop after bookings?**
It cannot happen. A trip is editable only while it has no bookings; from the first
booking it is strictly immutable. The only action left is cancelling the trip, which
cancels every booking, refunds all payments at 100 % and frees the seats — then the
driver republishes. Strict immutability was chosen deliberately: it is explicit,
verifiable and testable; a lighter "minor change" rule would be an extension with its
own free-cancellation semantics.

**4. Can a passenger book several seats at once?**
Yes. A booking carries **1 to 4 seats** over one contiguous segment range: a family of
4 fills a 4-seat car in a single booking. Availability is checked on **every** segment
of the range (`seats ≤ min(free seats per segment)`), not only the first. A booking
cannot span two disjoint ranges — that would be two bookings.

**5. Who rates whom, and when?**
Both participants, mutually: passenger → driver and driver → passenger. One review per
(booking, author) pair, enforced by a unique constraint. A review is only possible
once the booking is confirmed **and** the trip is completed — completed meaning the
driver confirmed it, or the arrival time plus the grace period has passed. Reviews can
never stay locked if the driver forgets to close the trip.

---

## Assumptions

- Single currency: **MAD**. Payment is **simulated**: no real provider.
- Admin accounts are created via fixtures or a console command, never public
  registration.
- Times are stored in **UTC**, displayed in `Africa/Casablanca`.
- A trip has at most **3 intermediate stops**.
- The demo OSRM/Nominatim servers may be unavailable: fallbacks are documented and the
  demo must never be blocked by a free API.

## Out of scope

Recurring trips · numbered seats · **partial booking cancellation** (a refund can be
partial, a booking cannot) · real payments · notifications and emails · commissions ·
multi-currency · drag-and-drop stop reordering · manual completion by the passenger.

---

## Journal

| Date | Entry |
|---|---|
| 01/12/2026 | File rewritten with owner approval: functional decisions only, plain English, no IDs; technical type-mapping notes moved to `ERD.md`. |
| 01/12/2026 | Answers to the five open questions restored with owner approval (required deliverable content). |
| 02/12/2026 | Changing a trip after its first booking: the driver cancels it (all bookings refunded in full), then edits the cancelled trip (allowed while it holds no confirmed booking) and republishes it. Edition and republication are owner-only; a completed trip can neither be edited nor republished; a trip whose departure has passed cannot be republished. Immutability keys on **confirmed** bookings: cancelled bookings do not block an edition. |
| 02/12/2026 | OSRM is called at edition time exactly like at creation time: an edition is a creation-like operation, uses the same preview service (cached by ordered city chain), at most one call per edition, and never at booking time or page render. |
| 02/12/2026 | The denormalized trip fields (departure/arrival city, departure/arrival time, total km, price per km, route geometry, estimated-distance flag) are rewritten atomically with the stop chain during an edition. They are never derived elsewhere, so they cannot drift from the stops. |
| 02/12/2026 | The search query uses an injectable UTC clock parameter instead of the database `NOW()` (testability, single time source); its SELECT lists named columns instead of `t.*`, its day window is computed as midnight in the caller's timezone converted to UTC, and results are ordered by departure with the trip id as tiebreaker. |
| 02/12/2026 | A review comment is optional and capped at 500 characters; the review rating range 1–5 is enforced by the review service (the column is a plain small integer, not the ERD's unsigned tinyint — the service guard carries the invariant). |

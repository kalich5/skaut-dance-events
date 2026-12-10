# Phase 12 — Reservation Engine

## Objective
Let a visitor hold seats, whole tables and standing tickets of a public event
for 15 minutes, with no double booking under concurrency, through a public
REST API. Phase 13 adds the selection UI on the map; checkout (14) and orders
(15) later turn a reservation into an order.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/07-reservations.md`
- `docs/requirements/02-domain-model.md`
- `docs/requirements/03-events.md` (sales window)
- `docs/requirements/05-ticket-types-and-pricing.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/13-accessibility-and-performance.md`

Relevant ADRs: ADR-0001, ADR-0003, ADR-0004 (whole-table atomicity),
ADR-0011, ADR-0012, ADR-0014, ADR-0018 (seat rows), ADR-0019, ADR-0020,
ADR-0021 (REST foundation).

## Decisions (2026-12-11)
- **Scope**: the engine plus public REST endpoints; phase 13 only adds UI.
- **Duration**: fixed 15 minutes from creation; adding items does not extend
  it. When it expires the whole reservation is released.
- **Limits**: the maximum number of tickets in one reservation is a field of
  the event (default 20, editable in the event form); creating reservations
  is rate limited per IP address (10 per 10 minutes per site).
- **Ownership**: a random 256-bit token returned once, stored only as a
  SHA-256 hash, sent back in the `X-SDE-Reservation` header (no cookie, no
  CSRF surface; the frontend keeps it in `sessionStorage`).
- Recorded as ADR-0022.

## Deliverables

### 1. Schema (`Migration_0005_Reservations`)
- `sd_reservations`: `id`, `event_id`, `token_hash` (unique), `expires_at`,
  `created_at`.
- `sd_reservation_items`: `id`, `reservation_id`, `event_id`,
  `ticket_type_id`, `object_id` (table or seat, null for standing),
  `whole_table`, `quantity`.
- `sd_seat_holds`: `event_id`, `seat_key`, `reservation_id`, `item_id`,
  `expires_at`; **primary key (`event_id`, `seat_key`)** — the database
  refuses a second hold on a seat, so two buyers can never hold one seat.
- `sd_events.max_tickets_per_reservation` (SMALLINT, default 20).

### 2. Domain and application
- `Domain\Reservation\Reservation` (ID, event, expiry, items) and
  `Reservation_Token` (generation with `random_bytes`, SHA-256 hash; lookup
  by hash, so no plain token is stored or compared).
- `Application\Reservation\Reservation_Service`:
  - `create(event)` — event on sale (Sales Open + sales window), rate limit
    checked by the caller; returns the reservation and the plain token once.
  - `add_seat(token, seat_key)`, `add_table(token, object_id)` (all seats of
    the table or none, ADR-0004), `add_standing(token, type, quantity)`,
    `remove_item(token, item_id)`, `release(token)`, `get(token)`.
  - Server-side checks only: the seat exists in the event snapshot, has a
    public type on sale (`Ticket_Type::is_on_sale`), the reservation is not
    expired, the event's ticket limit is not exceeded; standing capacity is
    checked with the type row locked (`SELECT … FOR UPDATE`) against active
    holds.
  - Every change runs in one transaction; expired holds of the event are
    deleted first (lazy expiry), then a duplicate-key error on
    `sd_seat_holds` becomes `Seat_Taken` (409).
  - Prices are quoted with `Price_Calculator` for display; nothing priced is
    stored (checkout recomputes, ADR-0003).
- `Wpdb_Reservation_Repository`.

### 3. Availability
- `Public_Hall_Map` counts active holds: held seats become `reserved`
  (block: own non-colour state and label; REST availability: `reserved`),
  standing availability is capacity minus active holds. Sold seats come with
  orders (phase 15).

### 4. Cleanup
- WP-Cron event `skaut_dance_events_reservation_cleanup` every 5 minutes per
  site deletes expired reservations, items and holds; scheduled on activation
  and for new sites, unscheduled on deactivation and uninstall. Correctness
  never depends on cron (lazy expiry).

### 5. REST (`skaut-dance-events/v1`, public, token header)
- `POST /events/{id}/reservations` → `201` `{ token, reservation }`
  (rate limited: `429 sde_rate_limited` with `Retry-After`).
- `GET /reservations/current`, `DELETE /reservations/current`.
- `POST /reservations/current/items` with one of
  `{ "seat": key }`, `{ "table": object_id }`,
  `{ "ticket_type": id, "quantity": n }`.
- `DELETE /reservations/current/items/{item}`.
- The reservation body: `id`, `event`, `expires_at`, `items` (type, seats,
  quantity, whole table, quoted price), `total`.
- Errors: missing/unknown/expired token → `404 sde_not_found` (no hint
  which); `409 sde_seat_taken`; `422 sde_invalid_reservation` with a code
  (`not_on_sale`, `limit_exceeded`, `capacity`, `not_a_table`, …).
- Responses `Cache-Control: no-store`. `docs/API.md` updated.

### 6. Admin
- Event form: "Maximum tickets per reservation" (1–100, default 20).

### 7. Documentation
- ADR-0022 — reservations; `docs/ARCHITECTURE.md`; `docs/API.md`.
- Status: 12 → DONE, 13 → READY; `MASTER.md` current phase → 13.

### 8. Tests (CI)
- Unit: token generation/hashing; limit and expiry rules; quote.
- Integration:
  - seat, table and standing reservations; whole table all-or-nothing when
    one seat is already held;
  - a second reservation of a held seat → `Seat_Taken`; the seat is free
    again after expiry (clock moved) without cron;
  - standing capacity never exceeded across reservations;
  - limit per reservation; not-on-sale events and types refused;
  - token isolation (another token cannot read or change a reservation);
  - REST: status codes, `429` after the rate limit, `no-store`;
  - cleanup cron removes only expired rows;
  - availability shows held seats as reserved;
  - multisite: holds and tokens of one site are invisible on another.
- Concurrency is enforced by the primary key and row locks; a true
  parallel test is left to the load-testing phase (32).

## Out of Scope
Selection UI (13); checkout, customer data and orders (14–15); turning a
reservation into an order; extending a reservation; admin view of active
reservations; a configurable rate limit.

## Acceptance Criteria
- No two active holds of one seat can exist (database-enforced).
- A whole table is held entirely or not at all.
- Expired reservations never block availability, with or without cron.
- All CI jobs green, PHPCS and PHPStan clean.

## Compatibility and Tests
The supported runtime is **WordPress 7.0+ and PHP 8.3+**. Every change of
behavior has automated tests compatible with the minimum versions.

## Definition of Done
- implementation complete, tests and static analysis passing in CI
- security (tokens, rate limit, IDOR) and Multisite reviewed
- documentation and ADR-0022 written, status updated, master phase advanced
- no unrelated changes; diff reviewed; committed on a feature branch

## Completion Report
Report:
1. implementation
2. changed files
3. tests/results
4. static analysis
5. security considerations
6. ADRs
7. limitations
8. exact next phase

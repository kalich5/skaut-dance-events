# Phase 09 — Ticket Types And Pricing

## Objective
Configure ticket types per event, tie them to the event's hall, and provide
the server-side price calculation that reservations and checkout (phases
12–14) will use. Nothing is sold in this phase.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/05-ticket-types-and-pricing.md`
- `docs/requirements/02-domain-model.md`
- `docs/requirements/03-events.md` (statuses, sales window)

Relevant ADRs: ADR-0001, ADR-0002, ADR-0003 (server-authoritative prices),
ADR-0004 (whole-table atomicity), ADR-0012 (money), ADR-0014 (event lifecycle,
optimistic locking), ADR-0018 (event hall snapshot, seat rows).

Also inspect `Domain\Event`, `Domain\Money`, `Domain\Hall\Event_Hall`,
`Event_Hall_Service`, `Wpdb_Event_Hall_Repository`, `Events_Screen` and their
tests.

## Decisions (2026-12-10)
- **Types and the hall**: every table and standalone seat of the event hall
  gets exactly one seated ticket type; all seats of a table share it. A
  standing type has no seats, only a capacity.
- **Whole-table price**: an optional price on the seated ticket type, valid for
  all its tables. Tables of a different size use a different type.
- **After Sales Open**: name, description, price, whole-table price, sales
  dates, visibility and active state can still change (orders keep the price
  they were bought for, phase 15). Assigning types to tables/seats, changing
  the kind, deleting a type and lowering a standing capacity are possible only
  in Draft and Preparing.
- Recorded as ADR-0019.

## Deliverables

### 1. Schema (migration 4)
- `sd_ticket_types`: `id`, `event_id`, `name` (VARCHAR 100), `description`
  (TEXT), `kind` (`seated` | `standing`), `price` (BIGINT UNSIGNED minor
  units), `table_price` (BIGINT UNSIGNED NULL, seated only), `currency`
  (CHAR 3), `capacity` (INT UNSIGNED NULL, standing only), `sales_start`,
  `sales_end` (DATETIME NULL, UTC), `visibility` (`public` | `hidden`),
  `active`, `sort_order`, `version`, `created_at`, `updated_at`;
  key (`event_id`, `sort_order`).
- `sd_event_seats.ticket_type_id` (BIGINT UNSIGNED NULL) plus key
  (`event_id`, `ticket_type_id`). Assignment is stored on the seat rows, so
  later availability and price queries need no join through the layout.
- Per site; dropped with the site and on uninstall (ADR-0011).

### 2. Domain
- `Domain\Ticket\Ticket_Type` (+ `Ticket_Type_Id`, `Ticket_Kind`,
  `Ticket_Visibility`): validation — name 1–100 chars, price ≥ 0 CZK,
  whole-table price only for seated types, capacity ≥ 1 only (and required)
  for standing types, sales end after start.
- `is_on_sale( Event $event, now )`: active, the event is on sale, and `now`
  is inside the type's own window (empty = the event's window). Visibility
  `hidden` means not offered on the public page (admin sales later).
- `Domain\Ticket\Price_Calculator` (pure): from a selection — single seats,
  whole tables and standing quantities, each with its ticket type and seat
  count — returns priced lines (`Money`, quantity, unit price, whether the
  whole-table price was used) and the total. A whole table costs the type's
  whole-table price when set, otherwise seats × price. Never takes a price from
  the caller. Mixed currencies or unknown types throw.

### 3. Application
- `Application\Ticket\Ticket_Type_Service`: `create`, `update` (version check;
  locked fields refused after Preparing with `Ticket_Type_Locked`), `delete`
  (Draft/Preparing only), `list( event_id )`.
- `assign( event_id, event_version, map<object_id, ticket_type_id|null> )`:
  Draft/Preparing only; only seated types of the same event; unknown object IDs
  refused. Written in one transaction with the event version claim used for the
  hall (ADR-0018), so it cannot race a status change.
- Reloading the hall from a template keeps the assignment for objects whose ID
  still exists; new objects are unassigned. Removing the hall clears it.
- Unassigned seats are not for sale. Opening sales is not blocked by them; the
  admin screen shows how many seats have no type.

### 4. Admin
- Event edit screen, section "Ticket types": list (name, kind, price,
  whole-table price, capacity or assigned seats, sales dates, visibility,
  active) with add / edit / delete; an edit form per type (nonce, version).
- Section "Seat assignment" (only with a hall, Draft/Preparing): one form with
  a row per table and standalone seat (number/label, seat count, type select);
  saved as one assignment. Locked text after sales open. A click-on-map
  assignment is out of scope (static preview stays).
- Prices are entered in CZK with up to two decimals and parsed as a string to
  haléře; no floats.
- Capability `sd_manage_events`; nonces bound to action and event/type.

### 5. Tests (CI)
- Unit: type validation, kinds, sales window, `Price_Calculator` (seats,
  whole table with and without table price — 8 × 350 = 2800 vs 2500, standing
  quantities, zero price, overflow, currency), price parsing, lock rules, stale
  version, assignment validation.
- Integration: migration 4 (single site, per site), CRUD round trip, assignment
  in a transaction with rollback, reload keeps assignment by object ID, locked
  after Sales Open (price still editable), event deletion removes types,
  admin handlers (nonce, capability, version), multisite isolation (IDs of
  another site do not resolve), site deletion drops the table.

### 6. Documentation
- ADR-0019 — ticket types and pricing.
- `docs/ARCHITECTURE.md` — ticket types section, migration 4.
- Status: 09 → DONE, 10 → READY; `MASTER.md` current phase → 10.

## Out of Scope
Public display and selection (10, 13); REST API (11); reservations and
availability counts (12); order items and stored purchase prices (15);
discounts, vouchers, fees, VAT; other currencies; assigning on the map.

## Acceptance Criteria
- All CI jobs green, including multisite.
- PHPCS, PHPStan clean.
- Every price comes from the server; no money value is a float.
- The seat-to-type assignment cannot change after sales open, and cannot race
  a status change.

## Compatibility and Tests
The supported runtime is **WordPress 7.0+ and PHP 8.3+**. Every change of
behavior has automated tests compatible with the minimum versions.

## Definition of Done
- implementation complete, tests and static analysis passing in CI
- security and Multisite reviewed
- documentation and ADR-0019 written, status updated, master phase advanced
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

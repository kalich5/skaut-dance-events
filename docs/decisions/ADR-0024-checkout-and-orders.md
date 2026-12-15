# ADR-0024 — Checkout and Orders

## Status
Accepted

## Context
Phase 14 turns a reservation into a guest order (requirement 06). The product
owner decided on 2026-12-15: checkout also assigns the variable symbol (moved
from phase 16), the form lives in the hall map block, attendee names are
optional per ticket and consent to the processing of personal data is
required and stored.

## Decision
- **Storage** (`Migration_0006_Orders`): `sd_orders` (buyer, total, status,
  due date, consent time, variable symbol unique, version), `sd_order_items`
  (one row per ticket: type name and price copied for history, seat or
  whole-table, optional attendee name), `sd_sold_seats` with the primary key
  (`event_id`, `seat_key`), and `sd_variable_symbols` (`year`, `last`).
- **One transaction** of plain statements in `Wpdb_Order_Repository::place`
  (a nested transaction would commit the outer one): lock the reservation
  (still active) and its holds (all seats still held), take the next
  variable symbol, insert the order and its tickets, mark the seats sold
  (`INSERT IGNORE` + row count, `Seat_Taken` otherwise) and only then delete
  the reservation.
- **Variable symbol** (ADR-0005): `INSERT … ON DUPLICATE KEY UPDATE last =
  LAST_INSERT_ID(last + 1)` per site and year; the year is taken in the site
  timezone; a rollback leaves no gap; more than 999 999 orders a year fail.
- **Prices**: the server prices every ticket again from the current types; a
  whole-table price is spread over its seats so the tickets add up exactly
  (the first seats take the remainder).
- **Sold inventory**: sold seats and sold standing tickets (orders not
  cancelled) are unavailable on the map and count against standing capacity
  when reserving. Holds and sales have separate keys, so after holding seats
  a reservation reads the sold seats with a share lock and refuses sold ones;
  the standing type row is locked before any count is read.
- **Status**: new orders are Pending Payment, due 3 days after creation;
  transitions and cancellation follow in phase 15.
- **REST**: `POST /reservations/current/checkout` (token header, rate limited
  per IP like reservations); invalid data → `422 sde_invalid_order` with the
  field and error code.
- **No guest order link yet**: nothing would use its token in this phase.

## Consequences
- The buyer gets the variable symbol and amount on screen; emails and payment
  instructions with QR come later (phases 17+).
- Phase 16 has no variable symbol work left.

## Related Requirements
06, 07, 08, 12

## Related Phases
14, 15, 16, 17

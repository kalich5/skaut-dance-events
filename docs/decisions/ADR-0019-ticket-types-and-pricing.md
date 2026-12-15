# ADR-0019 — Ticket Types And Pricing

## Status
Accepted

## Context
Requirement 05 asks for ticket types per event (name, description, price,
capacity, seat/table requirement, sales dates, visibility, active state),
individual and whole-table prices (8 × 350 CZK = 2800 CZK, whole table
2500 CZK), and server-side prices only (ADR-0003). Phase 08 stores one row per
sellable seat (ADR-0018). The decisions were answered on 2026-12-10.

## Decision
- **Storage** (migration 4): `sd_ticket_types` per event; money as
  `BIGINT UNSIGNED` minor units plus `currency` (ADR-0012); times in UTC.
  The assignment is the nullable `sd_event_seats.ticket_type_id`, so
  availability and prices can later be read from the seat rows.
- **Kinds**: a *seated* type is assigned to whole tables and standalone seats —
  all seats of a table share one type; a *standing* type has only a capacity.
  Seats without a type are not for sale; opening sales is not blocked by them,
  the admin screen shows how many there are.
- **Whole-table price**: optional, on the seated type, valid for all its
  tables; without it a whole table costs seats × price. Tables of a different
  size use a different type.
- **Prices** are computed only by `Domain\Ticket\Price_Calculator` from stored
  types; a selection (`Ticket_Selection`) carries the type, quantity and
  whether it is a whole table, never a price. Admin input is parsed from a
  decimal string (`Money::from_decimal`), never through a float.
- **Sales window**: a type sells when it is active, the event is on sale
  (ADR-0014) and the time is inside the type's own dates (empty = the
  event's). Hidden types are not offered publicly but can be sold by admins
  later.
- **After Sales Open**: name, description, prices, dates, visibility, active
  state and a higher capacity can change; orders keep their purchase price
  (phase 15). The seat assignment, the kind, deletion and a lower capacity need
  Draft or Preparing (`Ticket_Type_Locked`).
- **Concurrency**: the assignment uses the event version claim of ADR-0018 in
  a transaction. Type updates and deletions match the type version *and* the
  event status they were checked against
  (`… AND event_id IN (SELECT id FROM events WHERE id = ? AND status = ?)`),
  so a change decided before sales opened cannot land after it.
- **Hall reload** keeps the assignment of objects whose ID still exists;
  removing the hall drops the seats and with them the assignment. Standing and
  deleted types lose their seats in the same transaction. Deleting the event
  deletes its types.

## Alternatives
- A type per individual seat: more flexible, much more clicking, and a
  whole-table price would need extra rules.
- The buyer picks a type for any seat (price categories instead of zones):
  not what the organisers sell.
- A whole-table price per table or per table size: more precise, more admin
  work; can be added later without a schema change of the seats.
- Locking everything after Sales Open: simple, but prevents price corrections
  and extending a type's sale.

## Consequences
- Reservations (phase 12) read `ticket_type_id` from the seat rows and lock
  them; checkout (phase 14) prices with `Price_Calculator` and stores the
  result on order items (phase 15).
- The admin form loses its input on a validation error (the event form keeps
  it); acceptable while the form is short.
- No sort order: types are listed by creation (the phase file planned a
  `sort_order` column; left out until someone needs to reorder).

## Related Requirements
02, 03, 05

## Related Phases
09, 10, 12, 13, 14, 15

# ADR-0035 — Check-in

## Status
Accepted

## Context
Requirement 10 asks for event-day validation per ticket with duplicate-scan
protection, time and operator, ready for QR scanning later. Product owner
decisions of 2026-12-16: an admin screen made for phones without JS; only
tickets of paid orders; undo, a check-in export and a count on the Overview.

## Decision
- Tables (migration 0011): `sd_checkins` with the order item as PRIMARY KEY
  (event, operator, time) and `sd_checkin_log` (item, `check_in`/`undo`,
  operator, time). A check-in is `INSERT IGNORE`: of two operators at once
  only one row is written, the other sees "already checked in".
- `Application\Checkin\Checkin_Service` (rules, unit tested against the
  `Checkin_Store` interface): the ticket must belong to the event on screen
  and its order must be paid; undo removes the row; both are logged.
- `Admin\Checkin_Screen` (`sd_manage_checkin`): event select (default as on
  the Overview), one search over attendee name, buyer name (LIKE, escaped),
  VS, seat key, table (whole-table tickets and seat keys `<table>:`), at most
  50 tickets; one POST form per ticket with a nonce bound to the operation and
  ticket, PRG back to the same search with a message. 44 px touch targets,
  16 px inputs (no zoom on phones).
- Export `checkin` in the ADR-0034 action; "Checked in X / Y" card on the
  Overview (Y = tickets of paid orders).
- A future QR code carries a signed ticket ID (like ADR-0031) and calls the
  same service.

## Consequences
- Paying at the door needs an order manager to mark the order paid first.
- Seat keys are internal IDs (`t2:1`); the screen shows them as they are.

## Related Requirements
10, 11, 12

## Related Phases
26

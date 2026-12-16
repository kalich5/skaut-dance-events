# ADR-0032 — Event Overview

## Status
Accepted

## Context
Requirement 11 asks for a dashboard of an active event. Product owner
decisions of 2026-12-16: a new Overview screen first in the plugin menu with
sold / capacity, occupancy, orders by status, revenue, tickets by type,
active reservations and the sales state; reports and exports stay in phases
24 and 25.

## Decision
- `Admin\Overview_Screen` (`sd_view_reports`) is the first menu entry, so
  users with that capability land on it. Event select; default is the
  upcoming event that starts first, else the newest.
- Sold = tickets of orders that are not cancelled (paid, pending, overdue);
  capacity = seats with a ticket type + capacities of active standing types;
  occupancy = sold / capacity.
- Orders by status: count, tickets and amount per currency, from aggregate
  SQL in `Wpdb_Order_Query`. Revenue = paid orders.
- Tickets by type: sold (not cancelled), paid and paid amount, grouped by
  the type ID with the name stored on the ticket.
- `Application\Report\Event_Overview` computes capacity, active holds
  (`Seat_Holds` at server time) and the sales state (draft/preparing = not
  started, archived = ended).
- Server rendered, no JS, no charts.

## Consequences
- Figures are computed on each page view (no caching); fine for events of
  hundreds of orders.

## Related Requirements
03, 11

## Related Phases
23, 24

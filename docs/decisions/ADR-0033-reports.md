# ADR-0033 — Reports

## Status
Accepted

## Context
Requirement 11 lists reports; most figures are already on the Overview
(ADR-0032). Product owner decisions of 2026-12-16: extend the Overview, sales
over time as a table by day, payment reconciliation per event.

## Decision
Added to the Overview of the selected event:
- **Average paid order** = paid total / paid orders, integer minor units,
  rounded half up, per currency.
- **Sales by day**: orders grouped by the creation day in the site's UTC
  offset at query time (a DST change shifts orders near midnight by an hour);
  orders, tickets and amount of orders still valid, running totals, and how
  many orders of that day were cancelled since.
- **Payment reconciliation**: payments linked to the event's orders by status
  with count and amount; paid orders total, matched payments total and their
  difference (manual payments, partial payments, overpayments).
- Aggregate SQL in the read model `Wpdb_Order_Query` (`daily_totals`,
  `payment_totals`); no new tables, no charts, no JS.

## Consequences
- Unmatched payments without an order are not part of an event; they are on
  the Payments screen.

## Related Requirements
11

## Related Phases
23, 24, 25

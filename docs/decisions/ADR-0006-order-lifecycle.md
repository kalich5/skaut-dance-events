# ADR-0006 — Order Lifecycle

## Status
Accepted

## Context
The original requirement listed six order statuses (Pending Payment, Due, Overdue,
Paid, Cancelled, Completed) without defining the difference between Pending
Payment and Due or between Paid and Completed, and stated that unpaid orders "may"
be cancelled after the grace period.

## Decision
- Four statuses: Pending Payment, Overdue, Paid, Cancelled.
- Overdue means the 3-day deadline passed and the 24-hour grace period runs.
- After the grace period, unpaid orders are cancelled automatically, seats are
  released and the customer is emailed. Admin/Event Manager may extend the
  deadline first (Overdue → Pending Payment). An event-level setting may disable
  automatic cancellation.
- Paid → Cancelled is admin-only; any refund happens outside the plugin.
- "Completed" is dropped; it is derived from the event state.

## Alternatives
Keeping six statuses (Due = reminder sent, Completed = after check-in) or manual
cancellation only. Rejected: redundant states, and manual cancellation keeps seats
blocked indefinitely.

## Consequences
Automatic cancellation needs reliable scheduling (cron plus lazy checks) and must
be concurrency-safe with incoming payment matching.

## Related Requirements
06, 08, 09

## Related Phases
15, 18, 20, 21

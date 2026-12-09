# Requirement 06 — Orders and Checkout

Guest checkout is required; no WordPress account is necessary.

Customer fields:
- first name
- last name
- email
- phone

Optional per ticket (order item):
- attendee name — may be entered at checkout or added later via the guest order
  link or by an admin. Never required (data minimization).

Checkout validates event state, reservation ownership and server-side prices, then
creates the order atomically.

Order statuses (see ADR-0006):
- Pending Payment — created, within the payment deadline
- Overdue — payment deadline passed, within the 24-hour grace period
- Paid — fully paid (final for normal flow)
- Cancelled — cancelled by expiry or by an admin; seats released (final)

Allowed transitions:
- Pending Payment → Paid | Overdue | Cancelled
- Overdue → Paid | Pending Payment (deadline extended) | Cancelled
- Paid → Cancelled (admin only; refund handled outside the plugin)

"Completed" is not an order status; whether an event took place is derived from
the event state.

Payment due: 3 days after creation. Grace: 24 hours. After the grace period an
unpaid order is cancelled automatically, its seats are released and the customer
is notified. Admin/Event Manager may extend the deadline before that happens. An
event-level setting may disable automatic cancellation for that event.

Order items preserve historical pricing and purchase context.

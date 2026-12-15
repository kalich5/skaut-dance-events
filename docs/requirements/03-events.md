# Requirement 03 — Events

Event supports name, date, start/end time, venue, hall, seating, sales start/end,
payment configuration, status, notes and timestamps.

Lifecycle (stored statuses, answered G1, ADR-0014):
- Draft — visible only in the admin, freely editable
- Preparing — hall and tickets are being configured, nothing is sold
- Sales Open — tickets can be sold within the sales window
- Sales Paused — sales stopped temporarily
- Closed — the event is over or sales ended for good
- Archived — kept for records only

Allowed transitions:
- Draft → Preparing
- Preparing → Draft | Sales Open
- Sales Open → Sales Paused | Closed
- Sales Paused → Sales Open | Closed
- Closed → Archived | Sales Paused (closed by mistake)
- Archived → Closed

Sold Out is not a stored status: it is derived from availability while the event
is Sales Open and disappears when seats are released (cancelled order, expired
reservation).

Sales window: tickets are sold only while the status is Sales Open **and** the
current time is within the sales start/end (either may be empty = unlimited).
Time never changes the status by itself; outside the window the public sees
that sales have not started or have ended.

Deletion: only events in Draft or Preparing can be deleted (no orders or payments
exist yet); later events are archived instead.

Transitions must be validated. Multiple events may exist in the same year.
Historical order data must not be rewritten by later event configuration changes.

# Requirement 03 — Events

Event supports name, date, start/end time, venue, hall, seating, sales start/end,
payment configuration, status, notes and timestamps.

Lifecycle:
- Draft
- Preparing
- Sales Open
- Sales Paused
- Sold Out
- Closed
- Archived

Transitions must be validated. Multiple events may exist in the same year.
Historical order data must not be rewritten by later event configuration changes.

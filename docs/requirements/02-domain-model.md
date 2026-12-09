# Requirement 02 — Domain Model

Core entities:
- Event
- Hall Template
- Hall
- Hall Object
- Table
- Seat
- Ticket Type
- Reservation
- Order
- Order Item
- Payment
- Email Log

Events are the central business object. Multiple events can exist in one year.

A Hall Template is reusable. When assigned to an event, it is copied/snapshotted.
Later template changes must never modify an existing event.

Order Items must preserve historical purchase information so later configuration
changes do not rewrite history.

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

Supporting entities (approved after audit 00, G7):
- Event Settings — per-event configuration, e.g. automatic cancellation toggle
  (ADR-0006)
- Variable Symbol Sequence — per site and year (ADR-0005)
- Payment Import Batch — one imported bank statement file (req 08)
- Import Column Mapping — saved per site for the generic CSV import (req 08)
- Check-in Record — per ticket (order item): time, operator (req 10)
- Audit Note — who did what and when on orders and payments, incl. manual
  payment resolutions (ADR-0007)

Each entity gets its database table in the phase that first uses it; phase 02
provides only the migration framework.

Events are the central business object. Multiple events can exist in one year.

A Hall Template is reusable. When assigned to an event, it is copied/snapshotted.
Later template changes must never modify an existing event.

Order Items must preserve historical purchase information so later configuration
changes do not rewrite history.

# Requirement 10 — Check-in

Provide an architecture for event-day attendee validation.

Foundation:
- attendee lookup by optional attendee name, buyer name, order number or
  table/seat
- check-in per ticket (order item), not per order
- ticket/order validation
- check-in state
- duplicate scan protection
- timestamp
- operator identity where available

Future QR ticket scanning should fit the architecture. PDF/QR tickets are not MVP.

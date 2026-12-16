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

QR tickets and scanning are in the MVP since 2026-12-16 (phase 37A): a signed
QR code per ticket on the order page and in the email, scanning by phone camera
or barcode reader. PDF tickets and offline scanning are not MVP.

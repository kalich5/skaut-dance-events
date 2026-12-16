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

QR codes and scanning are in the MVP since 2026-12-16 (phases 37A and 37B):
guests come together, so each paid order has one signed QR code, on the order
page and in a PDF attached to the paid email. Scanning (phone camera or barcode
reader) shows the order; the staff unticks whoever is missing and confirms.
Per-ticket codes and offline scanning are not MVP.

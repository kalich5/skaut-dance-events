# Phase 37B — Order PDF with One QR Code

## Objective
Guests come to the event together, so the door checks a whole order. Each
paid order gets one PDF with the event, tables, seats, tickets and one QR code;
scanning it shows the order and the staff confirms whom to let in.

## Requirement change (approved 2026-12-16)
Phase 37A gave a QR code to every ticket and kept PDF out of the MVP. The
product owner changed it: one QR code per order, in a PDF. Separate per-ticket
codes and tickets are left for later (phase 50, future extensions).
Phase 37A is not merged yet; 37B builds on its branch and replaces the
per-ticket codes, so the per-ticket version never ships.

## Decisions (approved)
1. **Order code.** `SDE1.<event>.<order>.<signature>`, signed as in ADR-0046
   (HMAC over site, event and order; `Ticket_Code` keeps its name and takes the
   order id). No table; the order state is read on every scan.
2. **PDF** with the `setasign/tfpdf` library (LGPL, prefixed into
   `vendor-prefixed/` like the QR library) and the DejaVu Sans font for Czech.
   One A4 page (more if the order is long): event name, date, time and place;
   buyer, order number and variable symbol; every ticket with type, table,
   seat and attendee; ticket count and total; the QR code large, drawn as
   squares from the QR matrix (no GD needed). Only for paid orders.
3. **Delivery.**
   - The "Paid" email attaches `tickets-<VS>.pdf`; the per-ticket images of
     37A are removed.
   - The Order block shows one QR code and a "Download PDF" link for a paid
     order. The download uses the same signed order link as the page
     (`Order_Link`), so nobody else can fetch it.
4. **Scanning the order** (Check-in screen, online):
   - `POST /checkin/scan` answers with the order: buyer, VS, ticket count and
     each ticket (type, table, seat, attendee, checked in or not). Results:
     `ready` (paid, some tickets not checked in), `duplicate` (all checked
     in, with time and operator), `unpaid`, `other_event`, `invalid`.
   - The screen shows the order with a checkbox per ticket not yet checked
     in, all ticked; "Check in N" sends them to `POST /checkin/tickets`
     (existing). Unticking covers a guest who is missing.
   - Green for `ready`, orange for `duplicate`, red otherwise; sound and
     vibration as in 37A. Rate limit on invalid codes stays.
5. The search on the Check-in screen stays as the fallback.

## Out of scope
- Per-ticket QR codes and tickets (future).
- A PDF download on the admin Orders screen; offline scanning; wallet passes.

## Tests
- Unit: order code signing (tampered, other site, other event); scan results
  for an order (ready, duplicate, unpaid, other event, invalid).
- Unit: the PDF writer returns a valid PDF (`%PDF-` … `%%EOF`) with the event
  name and the VS in its text, for an order with Czech characters.
- Integration: scan and confirm on the demo data, partial confirmation (one
  ticket left), REST permissions (matrix), rate limit, multisite isolation;
  the paid email has the PDF attachment; the PDF link needs a valid order link.
- Vitest: the order view, checkboxes and confirmation.
- E2E: the guest's paid order page shows the QR and the PDF link; the door
  scans the order code, unticks one ticket, confirms, scans again (orange
  with one ticket left).

## Documentation
ADR-0046 updated (order code, PDF, confirmation; per-ticket version replaced),
`docs/requirements/10-check-in.md`, API, Czech guides and README,
third-party notices for tFPDF and DejaVu, status and MASTER.

## Status
READY (approved decisions; implementation needs "Ano, začni").

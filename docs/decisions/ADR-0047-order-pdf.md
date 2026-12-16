# ADR-0047 — Order PDF with one QR code

## Status
Accepted

## Context
Phase 37A (ADR-0046) gave a QR code to every ticket. The product owner
decided on 2026-12-16 that guests come to the event together: one PDF per
order with the event, tables, seats, tickets and one QR code, and the door
checks the whole order. Separate per-ticket tickets are left for later.
37A was not released, so its per-ticket version is replaced, not kept.

## Decision
- **Code:** `SDE1.<event>.<order>.<signature>`, signed as in ADR-0046 (HMAC
  over site, event and order; `wp_salt( 'auth' )` with a purpose suffix).
- **PDF:** `Order_Pdf` writes one A4 page (more for long orders) with
  `setasign/tfpdf` (LGPL-2.1) and DejaVu Sans (free licence, embedded and
  subset for Czech): event, date and venue, order number and buyer, the QR code
  drawn as squares from the QR matrix (no GD), each ticket with type, place
  and attendee, count and total. `Order_Pdfs` fills it from the order of the
  current site, for paid and not anonymized orders only.
- **Bundling:** `bin/prefix-vendor.php` copies tFPDF into
  `vendor-prefixed/setasign/tfpdf` under `SkautDance\Events\Vendor\tFPDF`
  and patches it so it never writes or includes font caches in the plugin
  folder and ignores `FPDF_FONTPATH` and `_SYSTEM_TTFONTS` of other plugins.
  Only DejaVu Sans and Sans Bold are shipped (1.4 MB).
- **Delivery:** the paid email attaches `tickets-<VS>.pdf`; the Order block of
  a paid order shows the QR code and a download link (`sde_pdf=1` on the
  signed order link, same check and rate limit as the page, no caching).
- **Door:** `POST /checkin/scan` no longer checks in. It returns the order
  (`ready`, `duplicate`, `unpaid`, `other_event`, `invalid`) with each
  ticket; the scanner ticks every ticket not yet in, the operator unticks who
  is missing and `POST /checkin/tickets` checks in the rest. A later scan of
  the same code offers the tickets still out.

## Alternatives
- Check in the whole order on scan: faster, but a missing guest would count
  as present (rejected by the product owner).
- Printable HTML instead of a PDF: no dependency, but nothing to attach.
- TCPDF or Dompdf: much larger.

## Consequences
- New bundled library tFPDF and fonts; the ZIP grows by about 1.5 MB.
- PDF text uses raw seat keys (`t2:3`) as the rest of the system does.

## Related Requirements
- `docs/requirements/10-check-in.md`, `09-emails.md`

## Related Phases
- Phase 37B — Order PDF with One QR Code

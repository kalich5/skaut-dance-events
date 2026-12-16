# Phase 37A — QR Tickets and Fast Check-in

## Objective
Give every paid ticket a QR code and let the door staff check tickets in by
scanning it with a phone camera or a barcode reader, faster than the search.

## Requirement change (approved 2026-12-16)
`docs/requirements/10-check-in.md` said "PDF/QR tickets are not MVP". The
product owner moved QR tickets into the MVP: QR codes on the order page and in
the email, scanning at the door. PDF tickets and offline scanning stay out.

## Decisions (approved)
1. **Ticket code, one per ticket (order item).** Text
   `SDE1.<event>.<item>.<signature>`; the signature is an HMAC-SHA256 over
   the site, event and item with a per-site secret (option created on
   activation and for new sites, never exported), cut to 128 bits, base64url.
   No new table: the code is checked on every scan, the ticket state is read
   live, so a cancelled or anonymized order stops working at once. Codes
   cannot be guessed or enumerated.
2. **Where the customer gets it.** The Order block shows the QR code (SVG,
   existing `Qr_Code`) with type, seat or table and attendee for every ticket
   once the order is paid. The "Paid" email links to that page and, where the
   server has GD, attaches one PNG per ticket. Nothing for unpaid orders.
3. **Scanning on the Check-in screen** (online only):
   - a code field that keeps focus: a USB or Bluetooth reader types the code
     and Enter; the camera button uses `BarcodeDetector` where the browser
     has it and the `jsqr` library otherwise (iPhone);
   - REST `POST /checkin/scan` (`sd_manage_checkin`, REST nonce) verifies
     the signature, the event chosen on the screen and the existing rules
     (paid, not checked in yet; the primary key decides between two gates);
   - the answer fills the screen green (checked in), orange (already checked
     in, with the time and operator) or red (not paid, other event, invalid),
     with a sound and vibration, and shows type, seat or table and name;
   - when the order has more tickets not yet checked in, one button checks
     them in too (groups at a table);
   - the search and buttons stay as the fallback without JavaScript.
4. Rate limit on scans per operator; invalid codes are logged without the code.

## Tests
- Unit: code signing and verification (tampered, other site, other event).
- Integration: scan endpoint permissions and nonce, paid/unpaid/other
  event/duplicate, parallel duplicate scans, rest of the order, multisite
  (a code of site A fails on site B), QR on the order page only when paid.
- Vitest: scan screen states.
- E2E: a reader types a demo ticket code, the screen turns green, a second
  scan turns orange.

## Deliverables
`src/` ticket code service, REST controller, Order block and email changes,
check-in scan script (`assets/src/checkin/`), npm dependency `jsqr`, tests,
ADR-0046-qr-tickets, guides (cs) updated, requirement 10 updated, status.

## Required Context
- `docs/requirements/10-check-in.md`, `09-emails.md`, `12-security-and-gdpr.md`
- ADR-0035 (check-in), ADR-0031 (order page), ADR-0027 (emails)

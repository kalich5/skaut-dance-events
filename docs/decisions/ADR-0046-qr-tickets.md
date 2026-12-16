# ADR-0046 — QR tickets and scanning at the door

## Status
Accepted; the per-ticket code and the scan that checks in at once are
replaced by ADR-0047 (one code per order, confirmed at the door) before release.

## Context
Check-in (ADR-0035) worked by searching names. The product owner moved QR
tickets into the MVP on 2026-12-16 (phase 37A; requirement 10 updated):
codes on the order page and in the email, scanning by phone camera or barcode
reader, online only, one code per ticket.

## Decision
- **Code:** `SDE1.<event>.<item>.<signature>`, the signature an HMAC-SHA256
  over site, event and ticket cut to 128 bits (base64url), keyed like the
  order links with `wp_salt( 'auth' )` and a purpose suffix
  (`Ticket_Code`, `Ticket_Codes`). No table: the ticket state is read on every
  scan, so cancelled or anonymized orders stop working at once. Rotating the
  WordPress salts invalidates codes (as it does order links); customers then
  open the order page again for new ones.
- **Customer:** the Order block shows one QR (SVG) per ticket with type, place
  and attendee once the order is paid; the paid email embeds one PNG per ticket
  (CID, as the QR Platba image) when PHP has GD, else it only links the page.
- **Door:** the Check-in screen gets a scanner (`assets/src/checkin/scan.ts`),
  hidden without JavaScript, where the search remains. A barcode reader types
  into the focused field; the camera uses `BarcodeDetector` or, where it is
  missing (iPhone), `jsqr`. The same code within 3 s is ignored.
- **REST:** `POST /checkin/scan` (event, code) and `POST /checkin/tickets`
  (event, up to 50 items), `sd_manage_checkin`, REST nonce for cookie
  sessions. Results: `checked_in`, `duplicate`, `unpaid`, `other_event`,
  `invalid`; tickets of another event are not described. Invalid codes count
  against the rate limiter per user (10 per 10 minutes); codes are not logged.
  The primary key of the check-in decides between two gates (ADR-0035).
- The answer is shown full width in green, orange or red with sound and
  vibration; for a fresh check-in the rest of the order can be checked in with
  one tap.

## Alternatives
- One QR per order: faster for groups but cannot tell who is missing.
- Offline PWA with a downloaded list: two gates could let one ticket in twice;
  much more work. Not in MVP.
- PDF tickets: not in MVP.

## Consequences
- New npm dependency `jsqr` (Apache-2.0), bundled into `checkin-scan.js`.
- Scanning needs a connection at the door.

## Related Requirements
- `docs/requirements/10-check-in.md`, `09-emails.md`, `12-security-and-gdpr.md`

## Related Phases
- Phase 37A — QR Tickets and Fast Check-in

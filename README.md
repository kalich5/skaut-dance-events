# Skaut Dance Events

WordPress Multisite-compatible event, hall, seating, ticketing, order and
bank-transfer payment management plugin for scout dance/ball events.

## Start here
1. `CLAUDE.md`
2. `docs/MASTER.md`
3. `docs/IMPLEMENTATION-STATUS.md`
4. the current phase file named in `docs/MASTER.md`

The project is intentionally implemented phase-by-phase.

Architecture: `docs/ARCHITECTURE.md`. Tests and CI: `docs/TESTING.md`.
Development: `docs/DEVELOPMENT.md`. User guides (Czech):
`docs/guide/cs/poradatel.md` (organizers) and `docs/guide/cs/provoz.md`
(installation and operations).

The admin hall editor and the public blocks are TypeScript built with
`@wordpress/scripts`: `npm ci && npm run build` (output in `build/`).

Installable ZIP: `bin/package.sh` (needs `zip`) writes
`dist/skaut-dance-events.zip`. A release: bump `Version` in
`skaut-dance-events.php` and `Stable tag` in `readme.txt`, then push a tag
`vX.Y.Z`; the Release workflow attaches the ZIP to a GitHub Release.

## Public blocks
- **Hall map** (`skaut-dance-events/hall-map`): choose the event in the block
  settings; the map is public from the opening of ticket sales. While sales
  are open visitors select seats, whole tables and standing tickets and see
  them in a cart held for 15 minutes (ADR-0023), then order as guests and get
  a variable symbol with bank details and a QR Platba code (ADR-0024, ADR-0026),
  followed by customer emails (ADR-0027).
- Payment managers import bank statements (Fio or mapped CSV) with a preview;
  re-imports add no duplicates (ADR-0028). Exact payments pay orders
  automatically; the rest wait for review (ADR-0029).
- Order managers list, search and edit orders (ADR-0030).
- Customers see their order on the page with the Order block, from the link in
  their emails (ADR-0031).
- The Overview screen shows sales, occupancy, revenue, sales by day and the
  payment reconciliation of an event (ADR-0032, ADR-0033).
- CSV exports of orders, tickets, customers and payments for Excel (ADR-0034).
- Check-in at the door on a phone, one check-in per paid ticket (ADR-0035).
- Accessible public map and checkout: keyboard, screen readers, WCAG 2.2 AA (ADR-0036).
- Phone friendly: cart bar and card layout of tables on small screens (ADR-0037). There are no shortcodes.
- GDPR: anonymize an order or a whole event, WordPress personal data export and erasure (ADR-0039).
- Templates can be overridden by copying `templates/<name>.php` to
  `<your theme>/skaut-dance-events/<name>.php`; the variables are listed in
  each template. Colours follow the theme (`--sde-*` custom properties on
  `.sde-hall-map`). ADR-0015, ADR-0020.
- **REST API** for custom frontends: the hall and live availability of a
  public event, and 15-minute reservations of seats, tables and standing
  tickets, see `docs/API.md` (ADR-0021, ADR-0022).

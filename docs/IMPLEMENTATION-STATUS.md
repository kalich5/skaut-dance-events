# Implementation Status

| Phase | Status | Tests | Notes |
|---|---|---|---|
| 00 | DONE | n/a (docs only) | Audit: `docs/audit/00-repository-audit.md` |
| 01 | DONE | unit + integration (single site, multisite) in CI | Skeleton, tooling, CI; see `docs/TESTING.md` |
| 02 | DONE | unit + integration (single site, multisite) in CI | Migration framework, provisioning, uninstall policy (ADR-0011) |
| 03 | DONE | unit + integration in CI | Money, variable symbol, order status, clock, IDs (ADR-0012) |
| 04 | DONE | unit + integration (single site, multisite) in CI | Roles and capabilities (ADR-0013), admin menu, settings, migration notice |
| 05 | DONE | unit + integration (single site, multisite) in CI | Events: lifecycle (ADR-0014), `sd_events` table, repository with optimistic locking, admin list/form |
| 06 | DONE | unit + integration (single site, multisite) in CI | Hall templates: layout JSON (ADR-0016), `sd_hall_templates`, import/export, SVG preview, admin screen |
| 07 | DONE | unit + integration (single site, multisite) + JS (Vitest) in CI | Visual hall editor (TS, @wordpress/scripts), REST layout save with version check (ADR-0017), static preview fallback |
| 08 | DONE | unit + integration (single site, multisite) in CI | Event hall snapshot: `sd_event_halls` + `sd_event_seats` (migration 3), atomic assign/reload/remove before sales (ADR-0018), first DB transaction |
| 09 | DONE | unit + integration (single site, multisite) in CI | Ticket types per event (`sd_ticket_types`, migration 4), seat assignment per table/standalone seat, whole-table price, server-side `Price_Calculator`, lock rules after Sales Open (ADR-0019) |
| 10 | DONE | unit + integration (single site, multisite) + JS in CI | Public hall map: dynamic block `skaut-dance-events/hall-map` (no shortcode), public read model (Sales Open/Paused/Closed only), themable SVG with non-colour seat states, summary table, pan/zoom, theme template overrides (ADR-0020) |
| 11 | DONE | unit + integration (single site, multisite) in CI | REST foundation `skaut-dance-events/v1`, public hall and availability reads (ADR-0021) |
| 12 | DONE | unit + integration (single site, multisite) in CI | Reservation engine: 15-minute holds of seats, whole tables and standing tickets (`sd_reservations`, `sd_reservation_items`, `sd_seat_holds`, migration 5), per-event ticket limit, token header REST, rate limit, cron cleanup (ADR-0022) |
| 13 | DONE | unit + integration (single site, multisite) + JS in CI | Public selection in the hall map block: seat and whole-table buttons, standing quantities, cart with server-quoted prices and countdown, token in localStorage, availability polling (ADR-0023) |
| 14 | DONE | unit + integration (single site, multisite) + JS in CI | Guest checkout in the hall map block: orders, tickets with server prices, sold seats, variable symbol per site and year (moved from phase 16), consent time, `POST /reservations/current/checkout` (migration 6, ADR-0024) |
| 15 | DONE | unit + integration (single site, multisite) in CI | Order lifecycle: history table (migration 7), `Order_Service` (cancel, mark paid, extend deadline), expiry job every 5 minutes honouring the event's auto-cancel setting, seats released on cancellation (ADR-0025) |
| 16 | DONE | — | Merged: variable symbols were implemented in phase 14 (ADR-0024); the product owner merged the rest into phase 17 |
| 17 | DONE | unit + integration (single site, multisite) + JS in CI | Bank transfer: site bank account in Settings (Czech number, IBAN derived), QR Platba (SPD) as locally generated SVG, `Payment_Provider` abstraction, payment details and QR in the checkout confirmation (ADR-0026) |
| 18 | DONE | unit + integration (single site, multisite) in CI | Customer emails (order created, reminder, overdue, cancelled, paid) through a queue with retries (migration 8), editable templates and sender in Settings, QR Platba PNG when GD is available (ADR-0027) |
| 19 | DONE | unit + integration (single site, multisite) in CI | CSV bank statement import: Fio preset and saved column mapping, preview then confirm, incoming payments only, deduplicated by fingerprint (migration 9, ADR-0028) |
| 20 | DONE | unit + integration (single site, multisite) in CI | Payment matching after import and on demand, partial payments add up, Needs Review reasons, manual pay/link/resolve with notes (migration 10, ADR-0029) |
| 21 | DONE | unit + integration (single site, multisite) in CI | Orders screen: filtered list, detail with items, payments, history and emails; cancel, extend, mark paid, edit contact and attendees, resend (ADR-0030). Next: guest order page |
| 22 | DONE | unit + integration (single site, multisite) in CI | Guest order page (Order block, signed link valid until event end + 30 days, `{order_link}` in emails); payments: import history, return to review, search and date filter (ADR-0031) |
| 23 | DONE | unit + integration in CI | Overview screen: sold/capacity, occupancy, orders by status, revenue, tickets by type, active reservations, sales state (ADR-0032) |
| 24 | DONE | unit + integration in CI | Overview reports: average paid order, sales by day with running totals, payment reconciliation per event (ADR-0033) |
| 25 | DONE | unit + integration in CI | CSV exports of orders, tickets, customers (Overview) and payments (Payments filter); Excel CSV with formula guard; export log (ADR-0034) |
| 26 | DONE | unit + integration in CI | Check-in screen for phones: search, check in paid tickets once, undo with log, check-in export, Overview count (ADR-0035) |
| 27 | DONE | JS (axe-core) + integration in CI | WCAG 2.2 AA for the public part and check-in: roving tabindex map, first-error focus, expiry announcement, named check-in buttons (ADR-0036) |
| 28 | DONE | JS (jsdom) + integration in CI, manual check at 375 px | Cart bar on phones, ticket tables as cards on narrow screens, stacked payment details (ADR-0037) |
| 29 | DONE | integration (capability matrix, hostile input) in CI | Security audit: no critical/high; fixed standing oversell race, links in emails, POST-only actions, ticket type capability; open items in `docs/security/AUDIT-2026-12.md` (ADR-0038) |
| 30 | DONE | integration in CI | Anonymization per order and event (typed confirmation, refused with a payment in review), WordPress personal data exporter and eraser, privacy policy text (ADR-0039) |
| 31 | DONE | integration in CI | Query counts do not grow with the event (30 vs 300 seats), map JSON under 150 kB, index orders (status, due_at) (ADR-0040) |
| 32 | DONE | load job in CI | 20 parallel workers: same seat, table vs. seats, checkout vs. cleanup, 300-seat sale, parallel payment import; four races fixed (ADR-0041) |
| 33 | DONE | integration in CI | Test matrix for requirement 14, REST route matrix, multisite orders and privacy tools, QR round trip; expiry cleanup made atomic |
| 34 | DONE | package, smoke, Plugin Check in CI | Installable ZIP (`bin/package.sh`), WP-CLI smoke install on single site and multisite, Plugin Check on the ZIP, release workflow on `v*` tags (ADR-0042) |
| 35 | DONE | — (docs only) | Czech organizer guide and operations guide (`docs/guide/cs/`), `docs/DEVELOPMENT.md`, `CONTRIBUTING.md`, full `readme.txt` |
| 36 | DONE | integration, smoke in CI | WP-CLI `demo create|delete`: marked scenario through the production services, no emails, exact removal (ADR-0043) |
| 37 | DONE | e2e in CI | Playwright on the ZIP with demo data: guest purchase (desktop, phone), import, review, cancel, check-in, export, seat race (ADR-0044); fix: deadlock retry in transactions (ADR-0045) |
| 37A | DONE | unit, integration, Vitest, e2e | Signed QR code per ticket on the order page and in the paid email; scanner on Check-in (camera, reader), REST scan routes (ADR-0046) |
| 37B | DONE | unit, integration, Vitest, e2e | One QR code per order in a PDF (tFPDF) attached to the paid email and on the order page; scan shows the order, staff confirms (ADR-0047) |
| 38 | IN PROGRESS | integration (demo buttons) | Czech UAT script `docs/uat/admin-uat.cs.md`; demo data from Settings (ADR-0048); waiting for the owner's UAT on hosting and defect fixes |
| 39 | BLOCKED | — | — |
| 40 | BLOCKED | — | — |
| 41 | BLOCKED | — | — |
| 42 | BLOCKED | — | — |
| 43 | BLOCKED | — | — |
| 44 | BLOCKED | — | — |
| 45 | BLOCKED | — | — |
| 46 | BLOCKED | — | — |
| 47 | BLOCKED | — | — |
| 48 | BLOCKED | — | — |
| 49 | BLOCKED | — | — |
| 50 | BLOCKED | — | — |

## Status values
- READY
- IN PROGRESS
- BLOCKED
- DONE
- DEFERRED

Update this file after every completed phase.

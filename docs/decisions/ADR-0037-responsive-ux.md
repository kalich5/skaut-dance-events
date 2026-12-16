# ADR-0037 — Responsive UX

## Status
Accepted

## Context
Requirements 13 and 15 ask for a public part usable from small phones to
desktop, with touch pan/zoom of the hall map (already ADR-0020). Product
owner decisions of 2026-12-16: a cart bar on phones, tables as cards on
narrow screens, manual verification with a checklist, no new dependencies.

## Decision
- **Cart bar** (`sde-hall-map__bar`, below 782 px): fixed to the bottom,
  shown while the selection has items and the cart section is off screen
  (IntersectionObserver; without it the bar stays on). It shows the number
  of tickets (`ticketCount`, a whole table counts its seats), total and
  remaining time, and a button that scrolls to and focuses the cart. It is
  not a live region; the status region announces changes (ADR-0036).
  Bottom padding respects the safe-area inset.
- **Tables as cards** (below 600 px): the ticket types table and the Order
  block table show each row as a card; cells print `data-label` with their
  column header, shown through `::before`. The header row is visually hidden
  but stays for screen readers. Pure CSS.
- Payment details stack label above value; the QR code scales to the width.
- `data-label` and the bar are part of the template contract
  (`hall-map.php`, `order.php`); themes with an older override keep the old
  layout.

## Verification
- jsdom test: bar summary, focus on the cart, axe still clean.
- PHP integration: `data-label` on the cells.
- Manual checklist before release: 375, 768 and 1280 px; portrait and
  landscape phone; pinch and pan of the map; the bar hides when the cart
  scrolls into view; check-in screen at 375 px.

## Consequences
- While the bar is visible it covers about 4 em at the very bottom of the
  page; the cart, which is what it points to, hides it once on screen.

## Related Requirements
13, 15

## Related Phases
28

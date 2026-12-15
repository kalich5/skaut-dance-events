# ADR-0023 — Public Selection and Cart

## Status
Accepted

## Context
Phase 13 lets visitors pick seats, whole tables and standing tickets on the
public hall map and see what they hold. The product owner decided on
2026-12-15: the cart lives inside the hall map block, seats are clicked one by
one with a "whole table" control for tables with a table price, the
reservation survives a reload until it expires, and availability is refreshed
after every change and every 30 seconds.

## Decision
- **Markup**: while sales are open the SVG is a `group` (children of
  `role="img"` are hidden from assistive technology); seats of public types
  are buttons (`aria-pressed`, `aria-disabled`, a name without the changing
  state), the body of a table whose seats share one type with a table price is
  a "whole table" button. The template gains a cart panel, a polite status
  region and quantity controls for standing types; the REST root and event ID
  are data attributes of the block wrapper.
- **Script**: the view script talks to the public reservation API
  (ADR-0022). The reservation the server returns is the only source of items
  and prices; the client formats them and never computes a price. Its own
  seats are drawn `selected` over the availability state (availability cannot
  tell whose hold a seat is).
- **Token**: kept in `localStorage` under the REST root plus the event ID
  (subdirectory multisite sites share an origin), removed on expiry, release
  or a `404`.
- **Freshness**: availability is loaded on start (the page may be cached),
  after every change and every 30 seconds while the page is visible.
- **Whole table over own seats**: adding a whole table first removes the
  reservation's own single-seat items of that table in the same transaction,
  so a visitor can upgrade to the whole table without a conflict with
  themselves.
- **Drag versus click**: the map captures the pointer only after it moves,
  so a press on a seat stays a click.
- **Template overrides** without the cart elements keep a read-only map.

## Consequences
- Availability counts in the summary table are those of the page load.
- Prices are formatted with two decimal places (CZK, EUR).
- "Continue" stays disabled until checkout (phase 14).

## Related Requirements
06, 07, 13, 15

## Related Phases
13, 14

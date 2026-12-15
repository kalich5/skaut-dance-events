# Phase 13 — Cart And Selection

## Objective
Implement public selection and reservation-aware cart behavior.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/06-orders-and-checkout.md`
- `docs/requirements/07-reservations.md`
- `docs/requirements/05-ticket-types-and-pricing.md`
- `docs/requirements/15-public-frontend-and-theming.md` (ADR-0015)

Also inspect relevant source code, tests and ADRs.

## Decisions (2026-12-15)
- **Cart placement**: a cart panel inside the hall map block (no new block).
- **Tables**: clicking a seat adds or removes it; a table with a whole-table
  price offers a "Whole table" button.
- **Persistence**: the reservation token is kept in `localStorage` per event
  and site until it expires, so a reload keeps the selection.
- **Freshness**: availability is reloaded after every change and every 30 s
  while the page is visible.
- Recorded as ADR-0023.

## Deliverables

### 1. Block markup (`templates/hall-map.php`, `Hall_Map_Block`)
- Seats with an available state become focusable buttons (`role="button"`,
  `aria-pressed`, accessible name with table/seat and price); tables with a
  whole-table price get a "Whole table" control.
- A cart panel: items (seat, table, standing), quoted prices, total, a
  countdown to `expires_at`, remove buttons, "Release all" and a "Continue"
  button (disabled placeholder for checkout, phase 14).
- Standing types in the summary table get a quantity control.
- A polite live region announces changes and errors (requirement 13).
- REST root, event ID and labels passed as data attributes; all strings
  translatable and filterable via the existing labels filter.
- Only for events with open sales; otherwise the map stays read-only.

### 2. View script (`assets/src/hall-map/`)
- Small typed REST client (`fetch`, `X-SDE-Reservation` header, no nonce —
  the token is the permission, ADR-0022); creates the reservation on the
  first selection.
- State: the reservation from the server is the only source of truth for
  items and prices; the client never computes prices.
- Errors mapped to messages: `409` seat taken (map refreshed), `422` with
  `data.error`, `404` expired (token dropped, cart cleared), `429` retry
  later.
- Availability polling (`/availability`, 30 s, paused when hidden).
- Selected seats get their own state (`--sde-seat-selected`) with a
  non-colour marker.
- Keyboard: Enter/Space toggles a seat; focus stays on the seat.

### 3. CSS (`blocks/hall-map/style.css`)
- Cart panel, quantity control, selected state; `:where()`, `sde-` BEM
  classes, theme presets (requirement 15).

### 4. Documentation
- ADR-0023 — public selection and cart; `docs/ARCHITECTURE.md`; README.
- Status: 13 → DONE, 14 → READY; `MASTER.md` current phase → 14.

### 5. Tests
- JS unit (Vitest): REST client (headers, error mapping), token storage and
  expiry, cart rendering from a reservation, countdown formatting.
- PHP integration: block markup for open sales (selectable seats, cart,
  whole-table control, data attributes, escaping) and read-only markup for
  paused/closed sales; label filter covers new labels.

## Out of Scope
Checkout form, customer data and orders (14–15); extending a reservation;
a separate cart block; seat suggestions; admin view of reservations.

## Acceptance Criteria
- A visitor can select seats, a whole table and standing tickets, see the
  server-quoted total and the countdown, remove items and release all.
- A reload within 15 minutes restores the cart; after expiry it is empty.
- Seats held by others appear reserved within 30 s without reload.
- Usable by keyboard and screen reader; states not by colour alone.
- All CI jobs green, PHPCS, PHPStan, ESLint and type check clean.

## Compatibility and Tests

The supported runtime is **WordPress 7.0+ and PHP 8.3+**.

If this phase changes executable behavior, add or update automated tests. Tests
must remain compatible with the minimum supported versions.

When useful, inspect the existing **Skaut Documents** repository/tests for proven
WordPress testing patterns, fixtures, bootstrap and CI techniques. Use it only as
a reference; do not add it as a runtime dependency.

## Validation
Run applicable:
- PHPUnit
- PHPStan
- PHPCS/WPCS
- JS/TS lint/build
- security checks

Review the complete Git diff.

## Definition of Done
- implementation complete
- tests passing
- static analysis passing
- security reviewed
- Multisite reviewed where relevant
- documentation updated
- ADRs updated where relevant
- implementation status updated
- master current phase advanced
- no unrelated changes
- diff reviewed
- committed on a feature branch

## Completion Report
Report:
1. implementation
2. changed files
3. tests/results
4. static analysis
5. security considerations
6. ADRs
7. limitations
8. exact next phase

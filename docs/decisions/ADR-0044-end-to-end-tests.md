# ADR-0044 — End-to-end tests with Playwright

## Status
Accepted

## Context
Phase 37 (Real World Test) asks for realistic end-to-end testing. Product owner
decisions of 2026-12-16: Playwright in CI; guest purchase, payments and orders,
check-in and exports, and a race for one seat.

## Decision
- Dev dependency `@playwright/test`; Chromium is installed in CI only.
- CI job `e2e` (needs `package`): `tests/E2E/setup.sh` installs the release ZIP
  into a clean WordPress 7.0 / PHP 8.3 with WP-CLI, pretty permalinks, a bank
  account, `wp skaut-dance-events demo create` (ADR-0043) and a page `/ples/`
  with the Hall map and Order blocks, served by `wp server` with 4 PHP workers.
  The admin password is random and masked.
- Specs (`tests/E2E/`), one worker, against the demo scenario:
  - `guest`: a seat and a whole table (desktop), a seat (phone), checkout,
    confirmation with variable symbol, amount and QR; the seats then show taken.
  - `admin` (serial): statement import pays demo order 8; the unknown-symbol
    payment is resolved with a note; cancelling demo order 7 frees its seat on
    the map; check-in and undo; check-in list CSV download.
  - `race`: two browser contexts click the same seat at once; exactly one holds
    it, the other sees the "taken" message and the seat unavailable.
- Selectors are roles and accessible names (ADR-0036), not CSS classes; the
  amount check does not depend on the number format.
- Failure screenshots and traces are uploaded as the `e2e-results` artifact.

## Consequences
- Every push runs the real browser flow on the packaged plugin.
- Specs rely on the demo scenario; changing it needs the specs updated.
- No emails are checked (CI has no mail server; the queue is covered by
  integration tests).

## Related Requirements
- `docs/requirements/14-testing-and-compatibility.md`

## Related Phases
- Phase 37 — Real World Test

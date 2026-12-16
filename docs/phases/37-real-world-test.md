# Phase 37 — Real World Test

## Objective
Run realistic end-to-end testing.

## Decisions (approved)
1. **Playwright E2E in CI.** New dev dependency `@playwright/test` (npm, dev
   only; Chromium installed in CI only). A CI job `e2e` needs `package`:
   installs the ZIP into a clean WordPress 7.0 / PHP 8.3 with WP-CLI (as the
   smoke job), runs `wp skaut-dance-events demo create`, sets the bank account
   and a page with the Hall map and Order blocks, serves it with `wp server`,
   and runs `tests/E2E/*.spec.ts`. Failure screenshots and traces are
   uploaded as an artifact.
2. **Paths covered**
   - Guest purchase: hall map, a seat and a whole table, cart, checkout form,
     order page with variable symbol and QR; desktop and phone viewport.
   - Payments and orders (admin): import a statement CSV for the new order,
     the order becomes paid; the review payment of the demo is resolved;
     an order is cancelled and its seats are free again on the map.
   - Check-in and exports: check in a paid ticket, undo, download a CSV
     export and check its header.
   - Seat race: two browser contexts pick the same seat; one gets the
     refusal, the map of the other shows it taken.
3. Selectors use roles and labels (the accessible names the a11y work added),
   not CSS classes. No production code changes unless a test finds a bug.

## Deliverables
- `tests/E2E/` specs and `playwright.config.ts`, `package.json` scripts,
  CI job `e2e`, ADR-0044-end-to-end-tests, `docs/TESTING.md`, status.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/03-events.md`
- `docs/requirements/04-halls-and-layout.md`
- `docs/requirements/05-ticket-types-and-pricing.md`
- `docs/requirements/06-orders-and-checkout.md`
- `docs/requirements/07-reservations.md`
- `docs/requirements/08-payments.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Implementation Rules
- Follow the established architecture.
- Keep business logic testable.
- Respect WordPress Multisite isolation.
- Add tests for important behavior.
- Never trust client-side business values.
- Do not introduce hidden dependencies.
- Document consequential decisions as ADRs.

## Out of Scope
Do not implement later phases except for minimal foundations explicitly required
by this phase.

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

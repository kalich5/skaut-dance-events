# Phase 24 — Reports

## Objective
Implement reports and sales/payment analytics.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/11-reports-and-exports.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- No new screen: the Overview (ADR-0032) gets the missing reports.
- Sales over time as a table by day, no chart, no JS.
- Payment reconciliation per event.
- To be recorded as ADR-0033.

## Detailed Scope
Added to the Overview of the selected event:
- **Average order value**: paid orders' total / their count (integer minor
  units, rounded half up), per currency.
- **Sales over time**: one row per day (site timezone) with orders created,
  tickets, amount, and running totals; orders that were cancelled later stay
  in the day they were created and are shown in a separate column.
- **Payment reconciliation** of the event's orders: incoming payments linked
  to them by status (matched, needs review, resolved) with count and amount;
  paid orders total vs matched payments total and the difference (e.g.
  orders marked paid manually or overpayments).
- Aggregate SQL in `Wpdb_Order_Query` (orders) and `Wpdb_Payment_Repository`
  (payments); the day grouping uses the site's UTC offset at query time.

## Tests
- Integration: average, days with running totals across two days, cancelled
  column, reconciliation with a manual payment and a matched one;
  capability as in phase 23.

## Out of scope here
CSV exports (phase 25), charts, date range filters.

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

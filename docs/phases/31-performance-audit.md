# Phase 31 — Performance Audit

## Objective
Perform performance audit and optimization.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/13-accessibility-and-performance.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Measure by counting SQL queries in integration tests (`$wpdb->num_queries`) on an
  event of 300 seats; fix a ceiling per path so N+1 and regressions fail CI.
- Fix N+1 queries and missing indexes now; anything else (e.g. caching) goes
  to the report only. Live availability is never cached.
- Measure the public map REST JSON for 300 seats and fix a size ceiling in a
  test (target under 150 kB).

## Plan
1. Fixture: an event with a hall of 300 seats (tables of 10) and ticket types.
2. Query-count tests with ceilings, independent of seat count (compare 30 vs
   300 seats where it shows N+1):
   - public map JSON (`Public_Hall_Map`), seat hold, release, checkout;
   - admin Overview, Orders list and detail, check-in search, CSV export;
   - payment import and matching of a statement of 100 rows;
   - reservation cleanup and order expiry cron runs.
3. Payload test: public map JSON for 300 seats under 150 kB; record the size.
4. Review indexes against the WHERE/JOIN/ORDER BY of the store queries; add a
   migration for missing ones.
5. Fix N+1 loops found by the tests (batch queries); behaviour unchanged.
6. Front end: confirm no polling and that a hold updates the map without a
   full reload (existing code); note in the report.
7. Report `docs/performance/AUDIT-2026-12.md` (measured counts, sizes,
   fixes, open items); ADR-0040.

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

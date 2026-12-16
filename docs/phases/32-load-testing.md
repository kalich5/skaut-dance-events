# Phase 32 — Load Testing

## Objective
Perform load/concurrency/database testing.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/07-reservations.md`
- `docs/requirements/13-accessibility-and-performance.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Parallel PHP processes against the MySQL of CI; no new dependency (no k6).
- Scenarios: race for one seat and one whole table; checkout against the
  expiry cleanup; parallel sale of a 300-seat event; two parallel payment
  import and matching runs.
- Own CI job on every push, with MySQL, a few minutes.

## Plan
1. `tests/Load/` driver: boots WordPress with the plugin on a real
   (non-transactional) test database, prepares the event (30 tables of 10),
   then starts N worker processes (`proc_open`, default 20) that wait for a
   shared start time and run one scenario step each; workers report JSON.
2. Scenarios and invariants checked after the run:
   - same seat: exactly one hold wins, the others get `seat_taken`;
   - same table: exactly one whole-table hold, no partial seats of it held;
   - checkout vs. cleanup: an order either has all its seats sold or none,
     no seat is both held by another and sold;
   - full sale: sold seats = 300 at most, no seat sold twice
     (`sold_seats` primary key), variable symbols unique, totals match
     prices;
   - payments: two parallel imports of the same statement store each row
     once; parallel matching pays each order once, one paid email each.
3. Report throughput and timing per scenario to the log (informative only).
4. CI job `load` (MySQL 8, PHP 8.3, WP 7.0); clean database per scenario.
5. Fix any race found (locking, unique keys), with a regression test.
6. Report `docs/performance/LOAD-2026-12.md`; ADR-0041.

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

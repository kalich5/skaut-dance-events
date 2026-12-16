# Phase 23 — Dashboard

## Objective
Implement event dashboard and KPIs.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/11-reports-and-exports.md`
- `docs/requirements/03-events.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- A new "Overview" screen, first in the plugin menu, capability
  `sd_view_reports`; an event select (default: the nearest upcoming
  published event).
- Indicators: sold / capacity and occupancy; orders by status (count and
  amount); revenue and tickets by type; active reservations and sales state.
- Reports and exports stay in phases 24 and 25.
- To be recorded as ADR-0032.

## Detailed Scope
- Read model `Wpdb_Event_Stats` (aggregate SQL only, per site):
  - tickets per status from `order_items` joined to `orders`;
  - capacity from the event hall (seats + standing capacities, ADR of the
    hall/ticket phases), whole tables counted by their seats;
  - occupancy = (paid + pending + overdue tickets) / capacity;
  - orders by status: count and total (integer minor units, per currency);
  - revenue = sum of paid orders;
  - tickets by type: sold count and paid amount;
  - active reservations: holds not expired at the server time;
  - sales state from the existing `Sales_State` logic.
- `Overview_Screen`: cards and two small tables, no JS, no charts; numbers
  escaped and formatted with `Money_Formatter` / `number_format_i18n`.

## Tests
- Integration: numbers for a fixture with paid, pending, overdue and
  cancelled orders, expired and active holds; capability check; multisite:
  the other site's orders are not counted.

## Out of scope here
Charts, sales over time, average order value, reconciliation report (24),
CSV exports (25).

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

# Phase 25 — Exports

## Objective
Implement authorized GDPR-aware CSV exports.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/11-reports-and-exports.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- CSV exports of orders, tickets, payments and customers (check-in list in
  phase 26; the tickets export serves until then).
- UTF-8 with BOM, `;` delimiter, amounts with a decimal comma: opens in Czech
  Excel by double click.
- Buttons in an "Exports" section of the Overview for the selected event; the
  Payments screen exports its current filter.
- To be recorded as ADR-0034.

## Detailed Scope
- One admin-post action `skaut_dance_events_export` with capability
  `sd_export_data`, a nonce per export type and event, and streamed output
  (`php://output`, rows read in pages of 500, no temporary files).
- Files `<event-slug>-<type>-<Y-m-d>.csv`, headers
  `Content-Disposition: attachment`, `Cache-Control: no-store`,
  `X-Content-Type-Options: nosniff`.
- Columns (translated headers):
  - orders: VS, status, first/last name, email, phone, tickets, amount,
    currency, due date, created, paid/cancelled date;
  - tickets: VS, order status, ticket type, seat/table, attendee, price;
  - payments: booking date, amount, currency, VS, counter-account, message,
    status, review reason, order VS, note;
  - customers: name, email, phone, orders, tickets, amount (not cancelled),
    grouped by email.
- **CSV injection**: values starting with `=`, `+`, `-`, `@`, tab or CR are
  prefixed with `'` (amounts are written by the plugin, not affected).
- Every export is logged (who, what, when) in the order-history-like audit:
  an action hook `skaut_dance_events_exported` and a row in the PHP error log
  is not enough; store it in a small option ring (last 50) shown on the
  Overview. GDPR: only what the columns need; anonymized data stays as it is.

## Tests
- Unit: the CSV writer (BOM, delimiter, quoting, injection prefix, decimal
  comma).
- Integration: each export's header and a row, capability and nonce,
  other site's data not exported (multisite), the export log.

## Out of scope here
Check-in export (26), XLSX, scheduled exports.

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

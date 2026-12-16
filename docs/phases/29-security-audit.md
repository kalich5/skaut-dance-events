# Phase 29 — Security Audit

## Objective
Perform security audit and remediation.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Audit by a checklist over requirement 12 plus an independent review by a
  separate security agent; findings ranked critical / high / medium / low.
- Fix critical and high findings in this phase, with tests; medium and low
  go into the report and are fixed when small.
- New automated tests: capability matrix and hostile input.
- Report in `docs/security/AUDIT-2026-12.md`; decisions as ADR-0038.
- Anonymization (requirement 12, GDPR) stays in phase 30.

## Detailed Scope
Checklist, for every entry point (admin-post actions, admin screens, REST
routes, blocks, cron, CSV import, exports, emails, uninstall):
- capability check and the right capability per the matrix (ADR-0013);
- nonce bound to the action and object; PRG;
- REST `permission_callback`, argument schemas, no data of other
  reservations/orders (IDOR), guest token checks (`hash_equals`);
- prepared SQL, `%i` for tables, `esc_like` for LIKE, no interpolation;
- sanitizing input, escaping output (HTML, attributes, URLs, emails, CSV);
- race conditions: seat holds, whole tables, check-in, payment matching,
  variable symbols;
- rate limiting of public routes and the order page;
- CSV import (size, encoding, formula and delimiter handling) and exports;
- secrets: HMAC keys, tokens never logged or put into URLs beyond the
  order link; no personal data in REST responses beyond the owner;
- Multisite isolation of every table, option and cron.

## Tests
- Integration: capability matrix — each admin action, export and protected
  REST route refuses each role without the capability and allows one with
  it.
- Integration: hostile input — script in event/type/attendee names is
  escaped in the block, order page, admin lists and emails; SQL wildcards
  in searches; formula cells in CSV exports; another visitor's reservation
  item or order ID is refused.

## Out of scope here
Anonymization and retention (phase 30); penetration testing of a live site.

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

# Phase 33 — Test Suite

## Objective
Complete automated unit/integration/REST/security tests.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/14-testing-and-compatibility.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Gap audit against requirement 14: list every important area, map it to the
  tests that cover it, write only the missing tests. No coverage threshold.
- REST matrix: every route called anonymously, without nonce, with a foreign
  token and with the right role; the expected status for each.
- CI matrix stays as is (PHP 8.3/8.4/8.5, WordPress 7.0/latest, multisite,
  load job).

## Plan
1. `docs/testing/TEST-MATRIX.md`: requirement 14 areas (Multisite isolation,
   migrations, domain rules, event lifecycle, hall snapshots, pricing,
   reservations, concurrency, whole-table atomicity, checkout, order
   transitions, variable symbols, payment matching, REST permissions,
   capabilities, guest access, security) mapped to test files and methods;
   gaps marked.
2. `tests/Integration/Rest_Matrix_Test.php`: all registered plugin routes
   (read from the REST server, so a new route without a row fails) 00d7
   anonymous / no nonce / foreign reservation token / allowed role; expected
   status codes.
3. Tests for the gaps found in step 1 (behaviour, not coverage).
4. ADR-0042 only if a decision arises; status and docs.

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

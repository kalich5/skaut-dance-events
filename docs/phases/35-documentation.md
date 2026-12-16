# Phase 35 — Documentation

## Objective
Complete developer/operator documentation.

## Decisions (approved)
1. **Language.** Organizer and operator documentation in Czech (users are
   Czech scouts): `docs/guide/cs/`. Developer documentation in English.
2. **Organizer guide** `docs/guide/cs/poradatel.md`: hall template and editor,
   event and its hall snapshot, ticket types and prices, sales window and the
   public page with the hall map and order blocks, orders and their states,
   bank statement import and matching (incl. ambiguous payments), manual
   payments, emails, check-in, overview and exports, GDPR (export, erase,
   anonymization), roles and who may do what.
3. **Installation and operations** `docs/guide/cs/provoz.md`: requirements
   (WP 7.0+, PHP 8.3+, MySQL InnoDB), installing the ZIP, multisite
   (network activation, per-site data), settings (bank account, payee, emails),
   WP-Cron and a real cron, backups of the `{prefix}sd_*` tables, uninstall and
   data removal, troubleshooting (migration error notice, emails, QR without GD).
4. **Developer guide** `docs/DEVELOPMENT.md` (English): local setup, checks,
   tests (unit, integration, load, smoke), packaging and release, the hooks,
   filters and theme template overrides the plugin offers, coding rules;
   `CONTRIBUTING.md` points to it.
5. **`readme.txt`**: description, installation, FAQ, privacy, changelog 0.1.0.

## Rules
- Document only behaviour that exists in the code; each claim checked against
  the source (hooks listed from a grep of `apply_filters`/`do_action`).
- No screenshots in this phase.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`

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

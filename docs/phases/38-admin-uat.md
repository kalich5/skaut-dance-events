# Phase 38 — Admin UAT

## Objective
Perform administrator/user acceptance testing.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Decisions (approved 2026-12-16)
1. **The product owner runs the UAT** from a Czech step-by-step script
   (`docs/uat/admin-uat.cs.md`); Claude writes the script, the environment
   and fixes the reported defects.
2. **Local environment: Docker Desktop + `@wordpress/env`.** No Docker or
   MySQL is installed yet: the owner installs Docker Desktop once.
   `.wp-env.json` starts WordPress 7.0 multisite with MySQL, the built
   plugin and a second site; `npm run uat` builds, starts, provisions the bank
   account, the order page with both blocks and the demo data (as
   `tests/E2E/setup.sh`), creates one user per plugin role and prints the
   URLs and logins. `npm run uat:stop` / `uat:reset` stop or wipe it. Email is
   caught, not sent (wp-env has no mail; the script installs no mail plugin
   but sends through a `pre_wp_mail` mu-plugin that writes each email and its
   PDF into `uat-mail/`).
3. **Script contents**, each step with the expected result and a column for
   OK / defect: hall editor; event and ticket types; public sale on desktop
   and phone (seat, whole table, 15-minute hold); order page and payment QR;
   bank statement import, matching, review queue, cash payment, cancel and
   refund; paid email with the ticket PDF; check-in by scanning the PDF code
   (phone camera), partial confirmation, undo; overview and CSV exports;
   roles (each plugin role sees only its screens); multisite isolation (second
   site has its own data); privacy export/erase; accessibility smoke
   (keyboard only, screen zoom 200 %).
4. **Defects** are reported by the owner in chat; each fix gets a test, goes on
   `feature/phase-38-uat-fixes`, and the script records the result. The phase
   is done when every step is OK or a defect is accepted as a known limitation
   (documented).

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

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
2. **Environment: the owner's WordPress hosting** (nothing can be installed on
   the work computer). The owner uploads the plugin ZIP (the `skaut-dance-events`
   artifact of a green CI run, or a GitHub release) through Plugins → Add New →
   Upload. Hosting often has no SSH or WP-CLI, so:
   - **demo data from the admin:** Settings gets a "Demo data" section with
     Create and Delete buttons (`manage_options`, nonce, the existing
     `Demo_Data`; refused when the site already has demo data), marked as not
     for production. WP-CLI keeps working;
   - the script starts with a checklist of the hosting: WordPress 7.0+, PHP 8.3+,
     pretty permalinks, outgoing email working, PHP GD (QR image in emails;
     the PDF works without it), multisite optional (the isolation steps are
     skipped on a single site);
   - test users per role are created by hand in Users (the script says how);
   - emails really go out: the tester buys with their own address, demo
     customers use `example.org` and get nothing.
3. **Script contents**, each step with the expected result and a column for
   OK / defect: hall editor; event and ticket types; public sale on desktop
   and phone (seat, whole table, 15-minute hold); order page and payment QR;
   bank statement import, matching, review queue, cash payment, cancel and
   refund; paid email with the ticket PDF; check-in by scanning the PDF code
   (phone camera), partial confirmation, undo; overview and CSV exports;
   roles (each plugin role sees only its screens); multisite isolation (second
   site has its own data); privacy export/erase; accessibility smoke
   (keyboard only, screen zoom 200 %). At the end: delete the demo data and
   check the site is clean.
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

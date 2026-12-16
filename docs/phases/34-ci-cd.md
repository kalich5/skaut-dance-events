# Phase 34 — CI/CD

## Objective
Complete CI/CD validation and packaging.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/14-testing-and-compatibility.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Findings
- The Plugin Check job packages with `git archive`; `/build/` is git-ignored, so
  the package has no compiled block and editor scripts. The real ZIP does not exist yet.
- No release workflow; the version lives in the plugin header and `readme.txt`.

## Decisions (approved)
1. **Package script + CI artifact.** `bin/package.sh` runs `npm ci && npm run build`,
   then `git archive HEAD` plus `build/` into `dist/skaut-dance-events/` and zips it
   to `dist/skaut-dance-events.zip`. CI uploads it as an artifact; Plugin Check runs
   on the unpacked package instead of `git archive`.
2. **Smoke test of the ZIP.** A job installs the ZIP with WP-CLI into a clean
   WordPress 7.0 (single site and multisite), activates it (network-wide on
   multisite) and checks: tables `{prefix}sd_*` exist and the schema version is
   the latest, REST namespace `skaut-dance-events/v1` is registered, the hall map
   block is registered, and `wp plugin deactivate` + `uninstall` run without errors.
3. **Release workflow on `v*` tags.** Checks that the tag, the plugin header
   `Version` and `readme.txt` `Stable tag` match, builds the ZIP with the same
   script and attaches it to a GitHub Release (`contents: write` only in this job).
   No WordPress.org SVN deploy.

## Out of scope (this phase)
- WordPress.org SVN deployment and secrets.
- Version bumps or changelog automation.

## Deliverables
- `bin/package.sh`, `.github/workflows/ci.yml` (package, smoke, Plugin Check on the
  ZIP), `.github/workflows/release.yml`.
- ADR-0042-packaging-and-release.
- Docs: `README.md` (how to build the ZIP), `docs/ARCHITECTURE.md`, status.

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

# ADR-0010 — Tests Run in CI Only

## Status
Accepted

## Context
The phase 00 audit found no local toolchain for WordPress tests (no database,
Composer, Docker or svn; PHP without required extensions). Options were Docker +
wp-env, a native setup, or CI-only.

## Decision
- PHPUnit (unit and WordPress integration, single site and Multisite), PHPStan,
  PHPCS/WPCS and Plugin Check run in GitHub Actions. CI is the authoritative
  validation; a change is done only when all CI jobs are green.
- No local test environment is required. A local setup for static analysis
  (PHP extensions + Composer) is optional and documented in `docs/TESTING.md`.
- Validation steps in phase files ("run PHPUnit, PHPStan, PHPCS") are satisfied
  by a green CI run on the feature branch; the completion report links the run.

## Alternatives
Docker + `@wordpress/env`, or a native PHP/MySQL/Composer/svn setup. Rejected for
now to avoid local setup; can be added later without changing the CI.

## Consequences
Every check requires a push of the feature branch, so feedback is slower and
pushing feature branches becomes part of every phase. CI must be in place
(phase 01) before any executable behavior is added.

## Related Requirements
14

## Related Phases
01, 33, 34

# Phase 00 — Repository Audit

## Objective
Audit the repository and establish a factual baseline before implementation.
This phase produces documentation only; it adds no executable code.

## Required Context
Read:
- `CLAUDE.md`, `AGENTS.md`, `README.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`
- all ADRs in `docs/decisions/`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/13-accessibility-and-performance.md`
- `docs/requirements/14-testing-and-compatibility.md`

## Deliverables
1. **Audit report** `docs/audit/00-repository-audit.md` containing:
   - **Inventory** — every tracked file with a one-line purpose; confirmation that
     no source code, tests, build tooling or CI exist yet.
   - **Repository hygiene** — `.gitignore` coverage for the planned stack
     (Composer `vendor/`, `node_modules/`, build output, IDE/OS files, local env
     files); `LICENSE` type and its compatibility with WordPress.org (GPLv2+);
     line-ending policy (Git currently warns LF→CRLF; propose `.gitattributes`);
     default branch and branch strategy.
   - **Documentation consistency** — cross-check of `MASTER.md`, requirements,
     ADRs and `CLAUDE.md`: contradictions, duplicated or missing rules, broken
     references, requirement/ADR numbering. Each finding with file and line.
   - **Remaining specification gaps** — open questions not resolved by
     ADR-0005…0009, each marked *blocking for phase N* or *non-blocking*.
   - **Toolchain baseline** — versions found locally of PHP, Composer, Node/npm,
     Docker/`wp-env`, WP-CLI, `gh`; what is missing for phase 01 to run PHPUnit,
     PHPStan and PHPCS/WPCS against WordPress 7.0 / PHP 8.3 (including Multisite
     test runs).
   - **Reference repository** — locate the *Skaut Documents* repository in the
     user's GitHub account (read-only, via `gh`). If found: summarize its test
     bootstrap, PHPUnit/PHPStan/PHPCS config, Multisite test setup, fixtures and
     CI matrix, and list which patterns phase 01 should adopt. If not found or not
     accessible: record that and stop this item (do not guess a repository name).
   - **Risk register** — top technical risks for the roadmap (e.g. concurrency
     and locking on MySQL/MariaDB, WP-Cron reliability for reservation expiry and
     auto-cancellation, hall editor complexity) with suggested mitigation and
     phase.
   - **Phase 01 input** — proposed concrete deliverables and acceptance criteria
     for phase 01 (to be completed and approved before phase 01 starts).
2. **Documentation fixes** — only factual, non-behavioral corrections found by the
   consistency check (typos, broken references, index mismatches). Any change to
   business rules is listed in the report as a question instead.
3. **Status update** — `docs/IMPLEMENTATION-STATUS.md` (00 → DONE, 01 → READY) and
   `docs/MASTER.md` current phase → 01.

## Out of Scope
- Creating `composer.json`, `package.json`, plugin bootstrap, CI or `.gitattributes`
  (proposals only; implemented in phase 01).
- Changing business requirements or ADR decisions.
- Writing to, forking or cloning the reference repository into this one.

## Acceptance Criteria
- The audit report exists and contains every section listed above.
- Every finding cites the file (and line where applicable) or the command used.
- Every remaining gap is classified as blocking (with phase) or non-blocking.
- Toolchain baseline states exact versions or "not installed" for each tool.
- No files outside `docs/` are changed.
- The user has reviewed the report and the proposed phase 01 input.

## Validation
- No PHPUnit/PHPStan/PHPCS/JS checks apply (no executable code).
- Check all relative links and file references in changed docs resolve.
- Review the complete Git diff; confirm documentation-only changes.
- Confirm no secrets or personal data (emails, tokens, local paths with user
  names) are written into the report.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation and status updated, master current phase advanced
- no unrelated changes; diff reviewed
- committed on a feature branch

## Completion Report
Report:
1. summary of findings
2. changed files
3. remaining gaps (blocking / non-blocking)
4. toolchain readiness for phase 01
5. reference repository findings
6. risks
7. proposed phase 01 deliverables
8. exact next phase

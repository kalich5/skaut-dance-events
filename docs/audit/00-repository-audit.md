# Audit 00 — Repository Baseline

Date: 2026-12-09 · Branch: `docs/clarify-business-rules` · Phase: 00

## 1. Inventory

84 tracked files, documentation only (`git ls-files`):

| Path | Count | Purpose |
|---|---|---|
| `.gitignore` | 1 | Ignore rules (see §2) |
| `LICENSE` | 1 | MIT license |
| `README.md` | 1 | Entry point, reading order |
| `CLAUDE.md` | 1 | Project rules for Claude Code |
| `AGENTS.md` | 1 | Agent operating sequence |
| `docs/MASTER.md` | 1 | Master specification and roadmap |
| `docs/IMPLEMENTATION-STATUS.md` | 1 | Phase status table |
| `docs/requirements/` | 15 | Requirements 01–14 + index |
| `docs/decisions/` | 10 | ADR-0001…0009 + index |
| `docs/phases/` | 52 | Phases 00–50 + index |

Confirmed: no PHP/JS source, no tests, no `composer.json`/`package.json`, no CI
workflows, no build tooling.

## 2. Repository hygiene

| Finding | Evidence | Proposal (phase 01) |
|---|---|---|
| `.gitignore` is the GitHub *WordPress site* template (ignores `/wp-admin/`, `/wp-includes/`, `wp-config.php` …), not a plugin template. Missing `vendor/`, `node_modules/`, build output, `.phpunit.result.cache`, coverage, `.env*`, IDE/OS files. | `.gitignore:1-2` | Replace with a plugin-oriented `.gitignore`. |
| No `.gitattributes`. Index is LF for all 84 files; local `core.autocrlf=true` produces CRLF in the working copy (`.gitignore`, `LICENSE`) and LF→CRLF warnings on every commit. | `git ls-files --eol`, `git config core.autocrlf` | Add `.gitattributes` with `* text=auto eol=lf` and `export-ignore` for `docs/`, `tests/` and dev config in release archives. |
| License is MIT. MIT is GPL-compatible and accepted on WordPress.org; the reference repository also uses MIT. | `LICENSE:1` | Keep; declare `License: MIT` in the plugin header and `composer.json`. Non-blocking. |
| Branches: `main` (= `origin/main`) and feature branch `docs/clarify-business-rules`. Remote `kalich5/skaut-dance-events` is **public**, so all docs are public. Branch protection could not be checked (`gh` not installed). | `git branch -a`, GitHub API | Feature branch → PR → `main`; enable branch protection with required CI once CI exists. |

## 3. Documentation consistency

| # | Finding | Evidence | Action |
|---|---|---|---|
| D1 | Requirement 14 (testing) was referenced by no phase except 00, although phases 01, 33 and 34 cover tooling, tests and CI. | `grep requirements/14 docs/phases` | **Fixed** in this phase: added to phases 01, 33, 34. |
| D2 | ADR-0001…0005 use a short format (Status/Decision/Rationale) instead of the structure suggested in `docs/decisions/README.md`. | `docs/decisions/ADR-0001…0005` | Non-blocking; leave as is. |
| D3 | Phase files do not list relevant ADRs (e.g. phase 20 does not mention ADR-0007). | `docs/phases/*.md` | Add ADR references when each phase file is completed (rule in `docs/phases/README.md`). |
| D4 | Requirement 02 domain model lacks entities implied by accepted decisions: payment import batch and saved column mapping (req 08), check-in record (req 10), variable symbol sequence (ADR-0005), payment review notes/audit trail (ADR-0007), event settings such as auto-cancel toggle (ADR-0006). | `docs/requirements/02-domain-model.md:3-15` | Update requirement 02 before phase 03 (question G7). |
| D5 | No contradictions found between `CLAUDE.md`, `MASTER.md`, requirements and ADRs after ADR-0005…0009. All file references resolve (the only missing path was this report). Requirement and phase titles match their file numbers. | scripted check of `docs/**/*.md` | — |

## 4. Remaining specification gaps

| # | Question | Evidence | Blocking |
|---|---|---|---|
| G1 | Which event state transitions are allowed? Is *Sold Out* set automatically and reverted when seats are released? — **Answered**: transitions in requirement 03; Sold Out derived from availability; sales window is a sale condition; delete only Draft/Preparing. | `03-events.md:11,15` | Phase 05 |
| G2 | Ticket types vs. seats: how is capacity of standing tickets modelled; can one table mix ticket types; is the whole-table price set per table or per ticket type; can single seats of a "whole-table" table be sold individually? | `05-ticket-types-and-pricing.md:4,12` | Phase 09 (affects 02/03 schema) |
| G3 | Reservation limits: max seats per reservation/guest, one active reservation per guest, is renewal allowed and how many times? | `07-reservations.md:7` | Phase 12 |
| G4 | Is "3 days" exactly 72 hours or the end of the third calendar day (site timezone)? Is the order number the variable symbol or a separate identifier? | `06-orders-and-checkout.md:32`, `10-check-in.md:6` | Phases 14–16 |
| G5 | When is the payment reminder sent? What is the difference between the "payment received" and "confirmed" emails? | `09-emails.md:5,9` | Phase 18 |
| G6 | Exact role → capability mapping (e.g. may Viewer export? may Event Manager see payments read-only?). — **Answered**: matrix in requirement 12 (Event Manager has full payment access; export for Administrator, Event Manager, Payment Manager). | `12-security-and-gdpr.md:17-26` | Phase 04 |
| G7 | Approve the domain model additions listed in D4. — **Answered: approved**, added to requirement 02. | `02-domain-model.md` | Phase 03 |
| G8 | Revenue definition in reports (paid only, or including unpaid orders). | `11-reports-and-exports.md:10,16` | Non-blocking (phase 23) |
| G9 | Is CZK the only currency in the MVP (QR Platba amount format, CSV filtering)? | `08-payments.md:40` | Non-blocking (phase 17) |
| G10 | Concrete rate-limit targets (checkout, reservation, guest-link lookup). | `12-security-and-gdpr.md:12` | Non-blocking (phases 11/14) |

## 5. Toolchain baseline (local, Windows)

| Tool | Status |
|---|---|
| PHP | 8.3.37 CLI, **no `php.ini` loaded**; of the checked extensions only `dom`, `json`, `xml` are enabled — missing `mysqli`, `mbstring`, `openssl`, `curl`, `zip` |
| Composer | not installed |
| Node / npm | 26.13.1 / 11.20.0 |
| Docker / `wp-env` | not installed |
| WP-CLI | not installed |
| MySQL / MariaDB | not installed |
| Subversion (`svn`, used by `install-wp-tests.sh`) | not installed |
| GitHub CLI `gh` | not installed |
| Git | 2.56.1 (Git Bash available) |

Consequence: PHPUnit (WordPress integration tests), PHPStan and PHPCS cannot run
locally today. Composer itself needs `openssl` (and practically `curl`, `zip`,
`mbstring`). Running WordPress tests needs a database and the WP test suite.

**Decided (P1): option C** — see ADR-0010.

Options considered for phase 01 (question P1):
- **A** Docker Desktop + `@wordpress/env` (PHP 8.3, WP 7.0, MySQL, Multisite in a
  container); Composer runs inside the container.
- **B** Native: enable PHP extensions, install Composer, MariaDB/MySQL and svn.
- **C** CI-only validation for WordPress tests; locally only Composer-based
  PHPStan/PHPCS and pure unit tests (still needs B's PHP extensions + Composer).

## 6. Reference repository

Found: `kalich5/skaut-drive-documents` (public fork of
`skaut/skaut-google-drive-documents`, description "A WordPress documents using
Google Drive as file storage"), inspected read-only through the public GitHub
API. Its name differs from "Skaut Documents"; please confirm it is the intended
reference (question P2).

Patterns worth adopting:
- **Integration tests on the WordPress test suite** — `WP_UnitTestCase`,
  `bin/install-wp-tests.sh`, `tests/bootstrap.php` loading the plugin on
  `muplugins_loaded`, `yoast/phpunit-polyfills`, PHPUnit 9.6,
  `forceCoversAnnotation`, `convertDeprecationsToExceptions`.
- **Multisite** — one CI job with `WP_MULTISITE=1`; multisite-only tests call
  `markTestSkipped()` when `! is_multisite()`; `factory()->blog->create()` and
  `active_sitewide_plugins` to simulate network activation (`Network_Test`).
- **Static analysis** — PHPStan level 8 with `szepeviktor/phpstan-wordpress`;
  PHPCS with WPCS 3, `PHPCompatibilityWP` (`testVersion 8.3-`,
  `minimum_wp_version 7.0`), Slevomat rules (strict types, type hints, cognitive
  complexity), prefix and text-domain rules.
- **CI** — platform check (`composer check-platform-reqs` on PHP 8.3), lint job,
  test matrix PHP 8.3 + WP 7.0 and PHP 8.4/8.5 + latest WP against MySQL,
  Plugin Check job, Dependabot, WordPress version checker.
- **Docs** — `docs/TESTING.md` describing how to run and add tests.

Not to adopt: `php-scoper`/`dist/` build (needed there for the bundled Google
client; this plugin has no runtime dependencies yet) and the Google Drive
fixtures. Check whether `php-stubs/wordpress-stubs` covers WordPress 7.0 (the
reference pins `^6.8`).

## 7. Risk register

| # | Risk | Mitigation | Phase |
|---|---|---|---|
| R1 | Double booking under concurrent requests. | InnoDB transactions; a database unique constraint on held/sold inventory per event seat as the final guard; row locks (`SELECT … FOR UPDATE`) for whole-table operations. | 02, 12 |
| R2 | WordPress test suite runs each test in a transaction and turns `CREATE TABLE` into temporary tables, so real concurrency and migrations cannot be tested inside `WP_UnitTestCase`. | Separate concurrency harness with independent DB connections; dedicated migration tests. | 02, 12, 32 |
| R3 | WP-Cron only runs on traffic; expired reservations and auto-cancellation may lag. | Lazy expiry checks on every availability read/write; document system cron (`DISABLE_WP_CRON`). | 12, 15, 39 |
| R4 | Auto-cancellation racing with an incoming payment (ADR-0006). | Lock the order row during both transitions; late payment → Needs Review (ADR-0007). | 15, 20 |
| R5 | Variable symbol sequence collisions. | Per-site/year sequence row incremented atomically inside a transaction; unique index on symbol. | 16 |
| R6 | Hall editor complexity (even with the reduced MVP, ADR-0009) and JS tooling choice. | Decide JS stack in phase 07 file; command-based undo model. | 07 |
| R7 | No local toolchain; validation possible only in CI. | Accepted: CI is the authoritative validation (ADR-0010); CI must be green before merge. | 01 |
| R8 | Network activation on large networks may time out (ADR-0008). | Batch provisioning plus lazy per-site migration. | 02 |
| R9 | Money formatting for QR Platba/SPD (decimal amount from integer minor units). | Single money value object with tested formatting. | 03, 17 |
| R10 | Guest token leakage. | Store only hashes, constant-time comparison, invalidate on anonymization. | 14, 30 |

## 8. Proposed phase 01 input

Deliverables:
- Main plugin file with header (`Requires at least: 7.0`, `Requires PHP: 8.3`,
  `Text Domain: skaut-dance-events`, `License: MIT`), PSR-4 autoload
  `SkautDance\Events\` → `src/`, minimal bootstrap class, activation /
  deactivation / uninstall entry points without tables (tables are phase 02),
  text-domain loading.
- `composer.json` with dev tooling as in §6; `phpcs.xml`, `phpstan.neon`
  (level 8), `phpunit.xml`, `tests/bootstrap.php`, `bin/install-wp-tests.sh`.
- Test suites: `unit` (pure PHP, no WordPress) and `integration`
  (`WP_UnitTestCase`); smoke tests that the plugin loads on a single site and on
  a network-activated multisite.
- `.gitignore` and `.gitattributes` per §2.
- GitHub Actions CI: platform check, lint (PHPCS + PHPStan), tests on PHP 8.3 +
  WP 7.0 and PHP 8.4/8.5 + latest WP, one multisite job, Plugin Check.
- `docs/TESTING.md` describing CI as the place where tests run (ADR-0010) and
  the optional local setup for PHPStan/PHPCS.
- No `package.json` until a phase needs JavaScript (07/10).

Acceptance criteria: CI green on all jobs; PHPCS and PHPStan clean; smoke tests
pass on single site and multisite; no business logic or database tables.

## 9. Questions for the user

- **P1** Local environment for phase 01 — **answered: C, tests only in CI**
  (ADR-0010).
- **P2** Is `kalich5/skaut-drive-documents` the intended "Skaut Documents"
  reference repository? — **answered: yes** (recorded in requirement 14).
- **G1–G7** Blocking specification gaps (§4), to be answered before the listed
  phase starts.

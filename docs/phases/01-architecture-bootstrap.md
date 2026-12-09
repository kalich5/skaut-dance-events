# Phase 01 — Architecture Bootstrap

## Objective
Create the plugin skeleton, development tooling, test infrastructure and CI, so
that every later phase can add behavior with tests validated in CI. No business
logic and no database tables in this phase.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`
- `docs/audit/00-repository-audit.md` (§2, §6, §8)

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/02-domain-model.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/13-accessibility-and-performance.md`
- `docs/requirements/14-testing-and-compatibility.md`

Relevant ADRs: ADR-0001 (multisite isolation), ADR-0008 (table provisioning —
hooks only, no tables yet), ADR-0010 (tests run in CI only).

Reference repository (read-only): `kalich5/skaut-drive-documents`.

## Deliverables

### 1. Plugin skeleton
- `skaut-dance-events.php` — plugin header: `Plugin Name: Skaut Dance Events`,
  `Requires at least: 7.0`, `Requires PHP: 8.3`, `Text Domain:
  skaut-dance-events`, `Domain Path: /languages`, `License: MIT`, version
  `0.1.0`; guards direct access (`ABSPATH`); defines a version constant and the
  plugin file constant; loads the Composer autoloader; boots the plugin.
- `src/` with PSR-4 namespace `SkautDance\Events\`:
  - `Plugin` — single entry point that registers hooks; no business logic.
  - `Lifecycle\Activator`, `Lifecycle\Deactivator` — empty-but-wired entry
    points; network activation iterates sites and new sites are hooked via
    `wp_initialize_site` (ADR-0008), calling a per-site provisioning method that
    is a no-op until phase 02.
  - Text-domain loading.
- `uninstall.php` — guarded by `WP_UNINSTALL_PLUGIN`; no data removal yet
  (data/uninstall policy is decided in phase 02).
- Layer directories agreed but created only when used: `Domain`, `Application`,
  `Infrastructure` (persistence, WordPress integration), `Admin`, `Rest`,
  `Public`. Documented in `docs/ARCHITECTURE.md`.

### 2. Tooling (Composer, dev only — no runtime dependencies)
- `composer.json`: `type: wordpress-plugin`, `license: MIT`, `php >=8.3`,
  `config.platform.php = 8.3`, PSR-4 autoload for `src/`, autoload-dev for
  `tests/`; dev dependencies following the reference: PHPUnit 9.6,
  `yoast/phpunit-polyfills`, PHPStan 2 + `szepeviktor/phpstan-wordpress`,
  WPCS 3, `phpcompatibility/phpcompatibility-wp`, `slevomat/coding-standard`,
  `dealerdirect/phpcodesniffer-composer-installer`. Commit `composer.lock`.
- Composer scripts: `lint` (phpcs + phpstan), `test:unit`, `test:integration`.
- `phpcs.xml`: WordPress standard, `testVersion 8.3-`, `minimum_wp_version 7.0`,
  prefixes `SkautDance\Events` / `sd_` / `skaut_dance_events`, text domain
  `skaut-dance-events`, Slevomat strict types and type hints, cognitive
  complexity limit.
- `phpstan.neon`: level 8, paths `src/`, `tests/`, the main plugin file and
  `uninstall.php`. Verify WordPress stubs cover 7.0; if not, record the gap in
  `docs/TESTING.md`.
- No `package.json` (JavaScript tooling arrives with phase 07/10).

### 3. Tests
- `phpunit.xml.dist` with two suites:
  - `unit` — pure PHP, no WordPress, no database (own bootstrap).
  - `integration` — `WP_UnitTestCase` via `tests/bootstrap.php` and
    `bin/install-wp-tests.sh`, plugin loaded on `muplugins_loaded`.
- Tests (each with `@covers`):
  - unit: plugin constants/version and `Plugin` hook registration with a fake
    hook registrar (no WordPress);
  - integration, single site: plugin loads, text domain is registered,
    activation and deactivation run without errors;
  - integration, Multisite (skipped when `! is_multisite()`): network
    activation runs provisioning for every existing site; creating a new site
    triggers provisioning for that site only; provisioning on one site does not
    affect another.

### 4. CI (GitHub Actions, ADR-0010)
`.github/workflows/ci.yml`, on push to any branch and on pull requests:
- **platform** — `composer check-platform-reqs --no-dev` on PHP 8.3;
- **lint** — PHPCS and PHPStan;
- **unit** — PHP 8.3, 8.4, 8.5;
- **integration** — MySQL service; matrix PHP 8.3 + WordPress 7.0, PHP 8.4 +
  latest, PHP 8.5 + latest; plus one job PHP 8.3 + WordPress 7.0 with
  `WP_MULTISITE=1`;
- **plugin-check** — WordPress Plugin Check against the plugin directory.
Pin action versions; cache Composer; least-privilege `permissions: contents:
read`.

### 5. Repository hygiene
- Replace `.gitignore` with a plugin-oriented one (`vendor/`, `node_modules/`,
  `.phpunit.result.cache`, coverage, `.env*`, IDE/OS files).
- Add `.gitattributes`: `* text=auto eol=lf`; `export-ignore` for `docs/`,
  `tests/`, `bin/`, `.github/`, dev config files.
- Renormalize line endings in the same commit as `.gitattributes`.

### 6. Documentation
- `docs/ARCHITECTURE.md` — layers, dependency direction (Domain depends on
  nothing; WordPress only in Infrastructure/Admin/Rest/Public), naming.
- `docs/TESTING.md` — suites, how CI runs them, how to add a test, Multisite
  test pattern, optional local static analysis setup.
- `README.md` — "Start here" points to the current phase named in `MASTER.md`.
- Status: 01 → DONE, 02 → READY; `MASTER.md` current phase → 02.

## Out of Scope
- Database tables, migrations, uninstall data removal (phase 02).
- Domain entities, value objects (phase 03).
- Admin menus, roles, capabilities (phase 04).
- REST routes, JavaScript tooling, release packaging and deployment (later
  phases; packaging is phase 34).
- Local test environment (ADR-0010).

## Acceptance Criteria
- All CI jobs are green on the feature branch; the completion report links the
  run.
- PHPCS and PHPStan (level 8) report no errors, without baseline files.
- Unit and integration suites pass on single site and Multisite; Multisite
  tests are executed (not skipped) in the multisite job.
- Plugin Check reports no errors.
- The plugin activates and deactivates without notices on WordPress 7.0 /
  PHP 8.3.
- No business logic, no database tables, no runtime Composer dependencies.
- `.gitattributes` in place; no LF→CRLF warnings on new commits.

## Validation
- Green CI run (ADR-0010) covering PHPUnit, PHPStan, PHPCS/WPCS and Plugin
  Check.
- Review the complete Git diff.
- Security review: direct-access guards, uninstall guard, CI permissions, no
  secrets in workflow files.
- Multisite review: provisioning hooks run per site and use the site's prefix.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch and pushed for CI

## Completion Report
Report:
1. implementation
2. changed files
3. CI run link and results
4. static analysis
5. security and Multisite considerations
6. ADRs
7. limitations
8. exact next phase

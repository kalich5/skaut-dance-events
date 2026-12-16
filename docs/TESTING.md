# Testing

Tests, static analysis and Plugin Check run in GitHub Actions
(`.github/workflows/ci.yml`); CI is the authoritative validation (ADR-0010).
A phase is done only when every CI job is green.

## Suites

| Suite | Config | Runs on | Needs |
|---|---|---|---|
| `unit` | `phpunit-unit.xml.dist` | PHP 8.3, 8.4, 8.5 | Composer only — no WordPress, no database |
| `integration` | `phpunit.xml.dist` | PHP 8.3 + WP 7.0, PHP 8.4/8.5 + latest WP, PHP 8.3 + WP 7.0 multisite | WordPress test suite (`bin/install-wp-tests.sh`) and MySQL |
| `js` | `package.json` (`npm run lint:js`, `typecheck`, `test:js`, `build`) | Node from `.nvmrc` | `npm ci` — ESLint, TypeScript, Vitest, webpack build |

PHPUnit 9.6 with `yoast/phpunit-polyfills`. `forceCoversAnnotation` is on, so
every test class needs `@covers` (or `@coversNothing`).

Other CI jobs: PHP 8.3 platform check (in the lint job), PHPCS (WPCS 3, PHPCompatibilityWP for
PHP 8.3+ / WP 7.0+, Slevomat rules), PHPStan level 8 with WordPress 7 stubs,
and WordPress Plugin Check on the release ZIP from `bin/package.sh` (`git archive`
without `export-ignore` files, plus `build/`). Further jobs: `load` (parallel
workers, `tests/Load/`, ADR-0041) and `smoke` (installs the ZIP with WP-CLI on
single site and multisite, `tests/Smoke/`, ADR-0042) and `e2e` (Playwright in
Chromium on the ZIP with demo data: guest purchase on desktop and phone, statement
import, payment review, cancellation, check-in, CSV export and a seat race;
`tests/E2E/`, ADR-0044).

`bin/install-wp-tests.sh` is the standard WP-CLI script taken from the reference
repository, without the download of a third-party `db.php` drop-in.

## Transactions in tests
The WordPress test suite wraps every test in a transaction, and START TRANSACTION
would commit it. Integration tests therefore give repositories a
`Tests\Integration\Savepoint_Transaction`; `Wpdb_Transaction` is tested on its
own with a temporary table (ADR-0018).

## Multisite tests
One integration job runs with `WP_MULTISITE=1` and `--fail-on-skipped`, so
multisite tests cannot silently skip there. Tests that need a network call
`markTestSkipped()` in `set_up()` when `! is_multisite()`, create sites with
`self::factory()->blog->create()` and simulate network activation through the
`active_sitewide_plugins` site option (see `Multisite_Provisioning_Test`).

## Adding a test
- Unit: `tests/Unit/<Name>_Test.php`, namespace `SkautDance\Events\Tests\Unit`,
  extends `PHPUnit\Framework\TestCase`; must not call WordPress functions — use
  fakes such as `Fake_Hooks`.
- Integration: `tests/Integration/<Name>_Test.php`, namespace
  `SkautDance\Events\Tests\Integration`, extends `WP_UnitTestCase`. WordPress
  rolls back the database and restores hooks after each test. Inject test
  doubles (e.g. `Recording_Site_Provisioner`) instead of relying on globals.
- Migration tests extend `Database_Test_Case` with fixture migrations from
  `tests/Integration/Fixtures`. The WordPress test suite turns `CREATE TABLE`
  into temporary tables, which keeps the per-test rollback; existence is checked
  by querying the table (temporary tables are not in `SHOW TABLES`). Real DDL
  side effects (implicit commits) are therefore not covered (audit risk R2).
- Concurrency tests cannot rely on `WP_UnitTestCase` transactions; they get a
  dedicated harness in phase 12.

## Optional local static analysis
Not required (ADR-0010). With Composer and PHP 8.3 (extensions `openssl`,
`mbstring`, `curl`, `zip`):

```sh
composer install
vendor/bin/phpcs
vendor/bin/phpstan analyse
vendor/bin/phpunit -c phpunit-unit.xml.dist
```

Integration tests additionally need MySQL and svn:
`bin/install-wp-tests.sh wordpress_test root '' 127.0.0.1 7.0` then
`vendor/bin/phpunit -c phpunit.xml.dist` (add `WP_MULTISITE=1` for multisite).

CI runs once per push to `main` or a `feature/**` branch (no separate
pull_request run), skips docs-only changes, cancels an older run of the same
branch and can be started by hand (`workflow_dispatch`).

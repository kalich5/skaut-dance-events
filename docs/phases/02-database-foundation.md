# Phase 02 — Database Foundation

## Objective
Provide a versioned, per-site migration framework for the plugin's custom
tables, run it on activation, for new sites and lazily on load, and define the
uninstall and site-deletion data policy. Feature tables are **not** created
here; each later phase adds its own tables as migrations (decision 2026-12-09).

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`
- `docs/ARCHITECTURE.md`, `docs/TESTING.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md` (table provisioning)
- `docs/requirements/02-domain-model.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/14-testing-and-compatibility.md`

Relevant ADRs: ADR-0001, ADR-0002, ADR-0008, ADR-0010.
Audit risks: R2 (temporary tables in the WP test suite), R8 (large networks).

## Deliverables

### 1. Migration framework (`SkautDance\Events\Infrastructure\Database`)
- `Migration` interface: `version(): int` (strictly increasing integers),
  `tables(): list<string>` (short names it creates, e.g. `events`), `up( wpdb ):
  void`.
- `Migrations` — ordered, validated list of all migrations shipped with the
  plugin (initially empty); rejects duplicate or non-increasing versions.
- `Table_Names` — single place that builds full names
  `{$wpdb->prefix}sd_<name>`; validates short names (`[a-z0-9_]+`); never
  hardcodes `wp_`.
- `Migrator` — for the **current site**:
  - reads the site option `skaut_dance_events_db_version` (default 0);
  - runs pending migrations in order, storing the version after each one, so a
    failure leaves a consistent, resumable state;
  - holds a per-site lock (atomic `add_option` with expiry) so concurrent
    requests never run migrations twice; a stale lock expires after 5 minutes;
  - on failure: stops, logs via `error_log` without sensitive data, keeps the
    last successful version, and surfaces an admin notice flag (UI in phase 04);
  - SQL conventions for migrations: `CREATE TABLE IF NOT EXISTS`, InnoDB,
    `$wpdb->get_charset_collate()`, explicit primary keys and indexes, no
    foreign keys to WordPress core tables.

### 2. Provisioning (replaces the no-op from phase 01)
- `Lifecycle\Schema_Site_Provisioner` implements `Site_Provisioner` by running
  the `Migrator`; wired in the plugin file instead of `Noop_Site_Provisioner`
  (which is removed).
- **Lazy check** on `plugins_loaded`: if the stored version is lower than the
  latest migration version, migrate the current site (cheap option comparison
  on every request, migration only when needed).

### 3. Data removal policy
- **Site deletion** (`wp_uninitialize_site`, ADR-0008): drop all plugin tables
  of that site and delete its plugin options.
- **Uninstall** (`uninstall.php`): for each site (all sites on multisite),
  delete plugin options and scheduled events; drop tables **only if** the site
  option `skaut_dance_events_delete_data_on_uninstall` is true (default false).
  The admin toggle for this option arrives in phase 04.
- Tables to drop are derived from `Migration::tables()`, never from a pattern
  match on the database.

### 4. Tests (CI, ADR-0010)
Test migrations live in `tests/` (fixtures), not in production code.
- Unit: `Migrations` ordering/validation; `Table_Names` prefixing and name
  validation.
- Integration, single site:
  - fresh site migrates to the latest version and creates fixture tables;
  - re-running is idempotent; partial failure keeps the last good version and
    resumes on the next run;
  - held lock prevents a second run; expired lock is taken over;
  - lazy check migrates an outdated site and does nothing when current;
  - uninstall keeps tables by default and drops them when the option is set.
- Integration, multisite (`--fail-on-skipped`):
  - network activation migrates every site with its own prefix;
  - a new site is migrated; a site deletion drops only that site's tables;
  - uninstall honours the option per site.
- Real tables in tests: the WP test suite rewrites `CREATE TABLE` to temporary
  tables (risk R2); migration tests disable that filter for their fixture
  tables and drop them in `tear_down()`. Documented in `docs/TESTING.md`.

### 5. Documentation
- `docs/ARCHITECTURE.md` — database section: migrations, naming, lock, lazy
  check, removal policy.
- `docs/TESTING.md` — how to test migrations with real tables.
- ADR-0011 — incremental schema via per-phase migrations and the uninstall data
  policy.
- Status: 02 → DONE, 03 → READY; `MASTER.md` current phase → 03.

## Out of Scope
- Feature tables (events, halls, tickets, orders, payments, …) — added by the
  phases that use them.
- Admin UI for the uninstall option and migration error notice (phase 04).
- Concurrency harness for reservations (phase 12).

## Acceptance Criteria
- All CI jobs green, including the multisite job with `--fail-on-skipped`.
- PHPCS and PHPStan level 8 clean, no baseline.
- No hardcoded `wp_`; all SQL identifiers come from `Table_Names`; no
  unprepared user input in SQL (there is none in this phase).
- Uninstall never drops tables unless the per-site option is set.
- `Noop_Site_Provisioner` removed; plugin activates on WP 7.0 / PHP 8.3 without
  notices.

## Validation
- Green CI run linked in the completion report.
- Review the complete Git diff.
- Security review: SQL built only from validated table names, uninstall guard,
  no data exposure in logs.
- Multisite review: per-site prefix, switch/restore symmetry, site deletion
  scope.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, ADR, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch, pushed, CI green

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

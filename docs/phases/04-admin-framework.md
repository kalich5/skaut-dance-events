# Phase 04 — Admin Framework

## Objective
Provide the plugin's roles and capabilities on every site, the admin menu and
screen architecture, the plugin settings screen (including the uninstall data
option from phase 02) and the database migration error notice. Feature screens
(events, halls, orders, …) are added by their phases.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`
- `docs/ARCHITECTURE.md`, `docs/TESTING.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/12-security-and-gdpr.md` (roles, capability matrix)
- `docs/requirements/13-accessibility-and-performance.md`
- `docs/requirements/14-testing-and-compatibility.md`

Relevant ADRs: ADR-0001, ADR-0008, ADR-0011.

## Decisions (2026-12-09, G6)
- Capability matrix as in requirement 12: Event Manager has full access to
  orders and payments (deviation from the original "without unrestricted payment
  access", decided by the user); export (`sd_export_data`) for Administrator,
  Event Manager and Payment Manager; Viewer and Check-in Manager cannot export.
- Recorded as ADR-0013.

## Deliverables

### 1. Capabilities and roles
- `Application\Capability` — backed enum of the nine `sd_*` capabilities.
- `Application\Roles` — the matrix: role slug → capabilities. Roles:
  `sd_event_manager`, `sd_payment_manager`, `sd_checkin_manager`, `sd_viewer`
  (each also gets `read` for the dashboard); the WordPress `administrator` role
  gets all `sd_*` capabilities. Display names translatable.
- `Lifecycle\Role_Installer` — installs/updates the roles and the administrator
  capabilities on the **current site** (roles are stored per site on multisite);
  idempotent; removes `sd_*` capabilities that are no longer in the matrix.
  - Runs as part of site provisioning (activation, new site, ADR-0008) and
    lazily on `plugins_loaded` when the stored option
    `skaut_dance_events_roles_version` is behind the matrix version.
  - Network super admins get every capability through WordPress core.
- Uninstall (every site): remove the four plugin roles and all `sd_*`
  capabilities from every role. Users who only had a plugin role keep their
  account without a role on that site. Documented in ADR-0013.

### 2. Admin menu and screens (`SkautDance\Events\Admin`)
- `Screen` interface: `slug()`, `title()`, `capability(): Capability`,
  `render(): void`.
- `Menu` — registers one top-level menu "Dance Events" and its screens on
  `admin_menu`. The top-level entry opens the first screen the current user may
  access; users without any `sd_*` capability see no menu.
- Every screen checks its capability again in `render()` (defense in depth) and
  escapes all output.
- Screens in this phase: **Settings** (`sd_manage_settings`). Feature phases add
  their screens to the list in the plugin file.

### 3. Settings screen
- WordPress Settings API (nonce, `options.php` handling, capability via
  `option_page_capability_*` filter = `sd_manage_settings`).
- Setting `skaut_dance_events_delete_data_on_uninstall` (boolean, default false,
  sanitized to bool) with a clear warning that uninstall then irreversibly drops
  all plugin tables of this site, including financial records.
- Per-site option; no network-level settings in this phase.

### 4. Migration error notice
- If `skaut_dance_events_db_error` exists, users with `sd_manage_settings` see
  an admin notice on all admin screens naming the failed schema version and
  that the update is retried automatically; no sensitive details.

### 5. Tests (CI, ADR-0010)
- Unit: the matrix in `Roles` equals requirement 12 cell by cell; every
  `Capability` case is granted to the administrator; `Menu` registration with
  the fake hooks.
- Integration, single site:
  - activation creates the four roles with exactly the matrix capabilities and
    grants all `sd_*` to administrators; re-running is idempotent; a removed
    capability is revoked; the lazy roles check updates an outdated site;
  - menu: for a user of each role, only the allowed screens are registered;
    a user without plugin capabilities sees no menu;
  - settings: saving requires `sd_manage_settings` and a valid nonce, value is
    sanitized to bool; `render()` refuses users without the capability;
  - notice shown only to `sd_manage_settings` holders and only when the error
    option exists;
  - uninstall removes roles and capabilities.
- Integration, multisite: network activation installs roles on every site;
  a new site gets roles; roles of one site do not change another site.

### 6. Documentation
- ADR-0013 — roles and capability matrix, per-site roles, uninstall behaviour.
- `docs/requirements/12-security-and-gdpr.md` — matrix (done with this plan).
- `docs/ARCHITECTURE.md` — admin section: screens, menu, capability checks.
- Status: 04 → DONE, 05 → READY (G1 open); `MASTER.md` current phase → 05.

## Out of Scope
- Feature screens and list tables (their phases), dashboard (phase 23).
- REST permission callbacks (phase 11).
- Network admin screens and network-wide settings.
- Assigning roles to users (done in the standard WordPress Users screen).

## Acceptance Criteria
- All CI jobs green, including multisite with `--fail-on-skipped`.
- PHPCS and PHPStan level 8 clean, no baseline.
- Every screen checks its capability; every form uses a nonce; all output
  escaped; all strings translatable with the text domain.
- Roles are per site; one site's roles never affect another site.

## Validation
- Green CI run linked in the completion report.
- Review the complete Git diff.
- Security review: capability checks on menu and render, nonce on settings,
  sanitization, escaping, no privilege escalation through role sync.
- Multisite review: roles and settings per site, switch/restore symmetry.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, ADR, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch, pushed, CI green

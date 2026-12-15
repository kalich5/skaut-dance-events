# Phase 05 — Events

## Objective
Implement the Event entity with its lifecycle (answered G1), its first database
table, a repository, application use cases and the admin screens to list,
create, edit, change the status of and delete events. Hall, ticket types and
payment configuration of an event are added by phases 08, 09 and 17.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`
- `docs/ARCHITECTURE.md`, `docs/TESTING.md`

Relevant requirements:
- `docs/requirements/02-domain-model.md`
- `docs/requirements/03-events.md` (lifecycle, sales window, deletion)
- `docs/requirements/06-orders-and-checkout.md` (automatic cancellation toggle)
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/13-accessibility-and-performance.md`

Relevant ADRs: ADR-0001, ADR-0003, ADR-0006, ADR-0011, ADR-0012, ADR-0013.

## Decisions (2026-12-09, G1)
- Stored statuses Draft, Preparing, Sales Open, Sales Paused, Closed, Archived
  with the transitions of requirement 03 (including the returns
  Closed → Sales Paused and Archived → Closed).
- Sold Out is derived from availability (phases 10/12), never stored.
- Sales window is a condition of selling, not a status change; no cron.
- Only Draft and Preparing events can be deleted.
- Recorded as ADR-0014.

## Deliverables

### 1. Domain (`SkautDance\Events\Domain\Event`)
- `Event_Status` — backed enum with the transition matrix and
  `can_transition_to()`/`transition_to()` (throws `Invalid_Event_Transition`),
  `is_deletable()` (Draft, Preparing).
- `Event_Id extends Entity_Id`.
- `Event` — entity:
  - name (1–200 characters after trimming), venue (0–200), notes (0–5000);
  - `starts_at` and `ends_at` (`DateTimeImmutable`, end after start);
  - optional `sales_start`/`sales_end` (start before end when both set);
  - `auto_cancel_unpaid` (bool, default true, ADR-0006);
  - status (new events start as Draft), `version` for optimistic locking,
    created/updated timestamps.
  - `is_on_sale( DateTimeImmutable $now )` = Sales Open and `now` inside the
    sales window (empty bounds are unlimited).
  - Validation errors throw `Domain_Exception` subclasses with a stable error
    code per field, so the admin can show translated messages.

### 2. Database (first feature migration, ADR-0011)
- `Migration_0001_Events` creates `{$wpdb->prefix}sd_events`:
  `id BIGINT UNSIGNED AUTO_INCREMENT`, `name VARCHAR(200)`, `venue
  VARCHAR(200)`, `notes TEXT`, `starts_at DATETIME`, `ends_at DATETIME`,
  `sales_start DATETIME NULL`, `sales_end DATETIME NULL` (all UTC),
  `auto_cancel_unpaid TINYINT(1)`, `status VARCHAR(20)`, `version INT
  UNSIGNED`, `created_at DATETIME`, `updated_at DATETIME`; indexes on
  `status` and `starts_at`.
- Appended to `Migrations::shipped()`.

### 3. Application (`SkautDance\Events\Application\Event`)
- `Event_Repository` interface: `find( Event_Id ): ?Event`, `list( ?Event_Status
  $status, int $page, int $per_page ): list<Event>`, `count( ?Event_Status )`,
  `insert( Event ): Event_Id`, `update( Event ): void` (throws
  `Concurrent_Modification` when the stored version differs), `delete( Event_Id
  ): void`.
- `Event_Service` use cases: `create`, `update`, `change_status`, `delete` —
  validate through the domain, use the `Clock`, refuse deletion outside
  Draft/Preparing, refuse unknown IDs.

### 4. Infrastructure
- `Infrastructure\Persistence\Wpdb_Event_Repository` — prepared SQL only,
  table name from `Table_Names`, current site only, UTC conversion,
  optimistic lock via `WHERE id = %d AND version = %d`.

### 5. Admin (`sd_manage_events`)
- **Events** screen: list table (`WP_List_Table`) with status filter,
  pagination, columns name, date, venue, status (plus derived note "sales
  window not open" when applicable); row actions Edit, Delete (only Draft/
  Preparing, with confirmation).
- **Add/Edit** screen: form with all fields (date/time inputs in the site
  timezone), status change limited to the allowed next statuses, translated
  validation messages, conflict message on concurrent edit.
- Every action goes through `admin-post.php` with a nonce and capability check;
  POST/redirect/GET; all input sanitized, all output escaped; strings
  translatable.
- Screens added to the menu before Settings.

### 6. Tests (CI, ADR-0010)
- Unit: `Event_Status` full transition matrix and deletability; `Event`
  validation (every field boundary), `is_on_sale` (status × window, empty
  bounds, boundaries); `Event_Service` with an in-memory repository and fixed
  clock (create, update, status change, delete refusal, unknown ID).
- Integration: migration creates the table; repository round trip (UTC,
  nullable fields), list/count/filter/paging, optimistic lock conflict, delete;
  admin handlers: missing capability, bad nonce, invalid input, forbidden
  transition, forbidden delete, success paths.
- Multisite: events of one site are invisible to another site's repository;
  site deletion drops the events table; uninstall honours the data option.

### 7. Documentation
- ADR-0014 — event lifecycle (G1 answers).
- `docs/requirements/03-events.md` — lifecycle detail (done with this plan).
- `docs/ARCHITECTURE.md` — persistence section (repositories, UTC, optimistic
  locking) and admin forms (admin-post, PRG).
- Status: 05 → DONE, 06 → READY; `MASTER.md` current phase → 06.

## Out of Scope
- Hall assignment (08), ticket types and prices (09), payment configuration
  (17), public pages (10), REST (11), Sold Out display (needs availability,
  10/12), audit notes (later phases).

## Acceptance Criteria
- All CI jobs green, including multisite with `--fail-on-skipped`.
- PHPCS and PHPStan level 8 clean, no baseline.
- Every state change validated on the server; forbidden transitions and
  deletions are impossible through the UI and through crafted requests.
- No SQL without `prepare()`; table names only from `Table_Names`.
- Events are strictly per site.

## Validation
- Green CI run linked in the completion report.
- Review the complete Git diff.
- Security review: capability + nonce on every action, IDOR (event ID only
  resolved within the current site), sanitization, escaping, CSRF, lost
  updates.
- Multisite review: per-site table and data, site deletion, uninstall.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, ADR, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch, pushed, CI green

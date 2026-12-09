# Phase 06 — Hall Templates

## Objective
Implement reusable hall templates: storage, a validated layout format, template
management in the admin, JSON import/export and a static SVG preview. The
visual editor follows in phase 07; event snapshots in phase 08.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/02-domain-model.md`
- `docs/requirements/04-halls-and-layout.md`
- `docs/requirements/13-accessibility-and-performance.md` (preview)

Relevant ADRs: ADR-0001, ADR-0002, ADR-0009, ADR-0011, ADR-0013, ADR-0014
(optimistic locking pattern).

Also inspect relevant source code (phase 05 events are the pattern to follow)
and tests.

## Decisions (2026-12-09)
- **Layout is one versioned JSON document** per template (schema version 1).
  The editor saves the whole document at once; seats become database rows only
  in the event snapshot (phase 08).
- **Tables carry a seat count**: shape (round/rectangle), table number and
  number of seats; seats are placed around the table automatically, single
  seats can get their own label or be disabled. Standalone seats (rows without
  a table) are separate objects.
- **Scope**: template management, layout validation, JSON import/export and a
  static SVG preview; no visual editing.
- Recorded as ADR-0016.

## Deliverables

### 1. Domain (`SkautDance\Events\Domain\Hall`)
- `Hall_Template_Id extends Entity_Id`.
- `Hall_Layout` — immutable value object parsed from an array (decoded JSON)
  with strict validation; `to_array()` returns the canonical form;
  `seat_count()` and `table_count()`.
  - Root: `schema` (= 1), `width`, `height` (integers 100–10 000, abstract
    units, 1 unit = 1 cm suggested), `grid` (1–500), `objects` (≤ 1000).
  - Every object: `id` (`[a-z0-9-]{1,32}`, unique), `type`, `x`, `y`,
    `width`, `height` (integers, inside the canvas), `rotation` (0–359),
    optional `label` (≤ 50 characters).
  - Types: `table`, `seat`, `stage`, `dance_floor`, `bar`, `area`,
    `blocked_area`, `label`, `decoration`.
  - `table`: `shape` (`round`|`rect`), `number` (1–20 characters, unique among
    tables), `seats` (1–30), optional `seat_labels` (seat index → label) and
    `disabled_seats` (indexes).
  - `seat`: `label` (unique among standalone seats), optional `row`.
  - `label`: `text` (1–200 characters).
  - Unknown keys and types are rejected; errors carry a path (e.g.
    `objects.3.seats`) and a stable error code.
- `Hall_Template` — entity: name (1–200), description (0–2000), layout,
  `version`, created/updated timestamps; `with_name()`, `with_layout()`,
  `duplicate()`.
- Templates can always be deleted: events keep their own snapshot (req 02).

### 2. Database
- `Migration_0002_Hall_Templates` creates `{$wpdb->prefix}sd_hall_templates`:
  `id`, `name VARCHAR(200)`, `description TEXT`, `layout LONGTEXT` (JSON),
  `layout_schema SMALLINT UNSIGNED`, `seat_count INT UNSIGNED` (derived, for
  the list), `version INT UNSIGNED`, `created_at`, `updated_at`; index on
  `name`. Appended to `Migrations::shipped()`.

### 3. Application (`SkautDance\Events\Application\Hall`)
- `Hall_Template_Repository`: `find`, `list( page, per_page )`, `count`,
  `insert`, `update` (optimistic lock), `delete`.
- `Hall_Template_Service`: `create` (empty layout of a given size), `rename`,
  `replace_layout`, `duplicate` ("Copy of …"), `delete`, `import( string
  $json, string $name )`, `export( id ): string` (canonical JSON).

### 4. Infrastructure
- `Wpdb_Hall_Template_Repository` — same rules as events: `%i` table names,
  prepared values, current site only, `WHERE id AND version`.
- JSON via `wp_json_encode`/`json_decode` with depth limit; invalid JSON is a
  validation error, never a fatal.

### 5. Admin (`sd_manage_halls`) — screen "Halls"
- List (`WP_List_Table`): name, seats, tables, last change; row actions Edit,
  Duplicate, Export, Delete (with confirmation).
- Add/Edit: name, description, canvas size, static SVG preview of the layout
  (server-rendered, escaped, accessible title/description, tables show their
  number and seat count).
- Import: upload a `.json` file (max 1 MB, MIME/extension checked, content
  validated by `Hall_Layout`, file never stored); creates a new template.
- Export: download `<sanitized-name>.json` (`Content-Disposition: attachment`,
  `nosniff`), capability + nonce checked.
- admin-post + nonce + capability, PRG, translated messages, conflict
  message on concurrent edit — like the Events screen.
- Menu position after Events.

### 6. Tests (CI)
- Unit: `Hall_Layout` — valid minimal and full documents, every rule
  (bounds, limits, unique ids/numbers/labels, unknown keys/types, seat
  index ranges), canonical round trip, seat and table counts; `Hall_Template`
  validation; service with in-memory repository (duplicate, import errors,
  conflicts).
- Integration: migration columns; repository round trip, paging, optimistic
  lock; admin handlers (capability, nonce, invalid upload, oversized file,
  import/export round trip, delete); preview escaping.
- Multisite: templates isolated per site; site deletion and uninstall drop the
  table.

### 7. Documentation
- ADR-0016 — hall layout format and template model.
- `docs/requirements/04-halls-and-layout.md` — layout format summary (done
  with this plan).
- `docs/ARCHITECTURE.md` — halls section.
- Status: 06 → DONE, 07 → READY; `MASTER.md` current phase → 07.

## Out of Scope
Visual editor (07), assigning a template to an event and seat rows (08),
ticket types and prices (09), public map (10), REST (11).

## Acceptance Criteria
- All CI jobs green, including multisite.
- PHPCS and PHPStan clean, no baseline.
- No layout reaches the database without passing `Hall_Layout` validation,
  including imports and crafted requests.
- Templates are strictly per site; IDs resolve only within the current site.

## Validation
- Green CI run; full diff review.
- Security review: capability + nonce on every action, upload handling
  (size, type, no storage, JSON depth), export headers, SVG output escaping,
  IDOR, lost updates.
- Multisite review: per-site table and data, site deletion, uninstall.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, ADR, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch, pushed, CI green

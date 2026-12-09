# Phase 07 — Hall Editor

## Objective
Implement the SVG visual hall editor (MVP scope of ADR-0009) on the hall edit
screen. It edits the layout document of ADR-0016 in the browser and saves it
through a REST endpoint; the server validates every save. This is the plugin's
first JavaScript and introduces the JS/TS toolchain.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/04-halls-and-layout.md`
- `docs/requirements/12-security-and-gdpr.md` (REST permissions)
- `docs/requirements/13-accessibility-and-performance.md`

Relevant ADRs: ADR-0003, ADR-0009, ADR-0013, ADR-0014 (optimistic locking),
ADR-0016 (layout format).

Also inspect the phase 06 hall code (`Domain\Hall`, `Hall_Template_Service`,
`Halls_Screen`, `Hall_Layout_Preview`) and its tests.

## Decisions (2026-12-09)
- **Stack**: TypeScript, built with `@wordpress/scripts`; UI with
  `@wordpress/element` (React) and `@wordpress/components`, loaded as WordPress
  script dependencies (no bundled copy, no CDN). Tests via `wp-scripts` (Vitest since `@wordpress/scripts` 36; see ADR-0017).
- **Saving**: REST endpoint
  `PUT /skaut-dance-events/v1/hall-templates/{id}/layout` with the loaded
  version; conflicts return 409, validation errors 422 with the document path.
- **Save mode**: explicit Save button (and Ctrl+S); warning before leaving with
  unsaved changes; no autosave.
- **Placement**: the editor replaces the static preview on the Edit Hall
  screen. Without JavaScript the static preview and import/export stay usable.
- Recorded as ADR-0017.

## Deliverables

### 1. Toolchain
- `package.json` (private, pinned Node LTS via `.nvmrc`), `@wordpress/scripts`,
  TypeScript, `tsconfig.json`; scripts `build`, `start`, `lint:js`, `test:js`.
- Source in `assets/src/hall-editor/`, output in `build/` (gitignored, built in
  CI and for releases). `build/*.asset.php` supplies dependencies and version.
- CI job "JS (lint, type check, test, build)"; PHP integration tests run with a
  built bundle.
- No runtime dependency outside WordPress core scripts.

### 2. REST (`Infrastructure\Rest`)
- Namespace `skaut-dance-events/v1`, registered on `rest_api_init`.
- `GET  /hall-templates/{id}/layout` → `{ layout, version }`.
- `PUT  /hall-templates/{id}/layout` with `{ layout, version }` →
  `{ version, seat_count, table_count }`; calls
  `Hall_Template_Service::replace_layout()`.
- `permission_callback`: `current_user_can( 'sd_manage_halls' )`; cookie auth
  with the `wp_rest` nonce. IDs resolve only on the current site (404 otherwise).
- Errors: 400 malformed body, 404 unknown template, 409 version conflict,
  413 body over 1 MB, 422 `{ code, path }` from `Invalid_Hall_Layout`.
- The response never echoes request data unvalidated.

### 3. Editor (browser)
- Model: the layout document in the ADR-0016 shape; every change is a command
  (add, delete, move, resize, rotate, duplicate, change property) on an
  undo/redo stack, so multi-select and z-order can be added later without a
  format change.
- Canvas: SVG with grid, zoom (buttons, Ctrl + wheel), pan (Space + drag,
  scrollbars), snapping to the grid; tables drawn with seats from the same
  placement rules as `Table_Seats` (shared fixtures keep TS and PHP in step).
- Toolbar: add each object type, duplicate, delete, undo, redo, zoom, Save.
- Properties panel for the selected object: position, size, rotation, label,
  type fields (table shape, number, seat count, seat labels, disabled seats;
  seat row/label; label text).
- Client-side validation mirrors the server rules for instant feedback; the
  server stays authoritative.
- Keyboard: Tab/Shift+Tab through objects, arrows move by grid step (Shift =
  1 unit), Delete, Ctrl+D duplicate, Ctrl+Z / Ctrl+Shift+Z, Ctrl+S, Escape
  deselects; visible focus; status messages in an `aria-live` region; states
  not shown by color alone.
- Desktop only (ADR-0009); on narrow screens a notice points to the static
  preview.
- Conflict (409): message, keep local changes, offer reload; 422: select the
  object from the error path and show the message.

### 4. Admin integration
- `Halls_Screen` edit view renders a mount element with the template ID,
  version and translated strings; the static preview stays inside it as the
  no-JS fallback.
- Scripts and styles enqueued only on the Halls edit screen; translations via
  `wp_set_script_translations`.

### 5. Tests (CI)
- PHP unit: REST controller logic with the in-memory repository (status codes,
  error mapping).
- PHP integration: route registration, permission (other roles 403, logged
  out 401), nonce, round trip GET/PUT, 409, 422 path, 413, other-site ID 404,
  multisite isolation; enqueue only on the edit screen.
- JS (Vitest): commands and undo/redo, snapping, seat placement against shared
  fixtures, client validation, keyboard handlers, save flow (success, 409, 422)
  with mocked `apiFetch`.

### 6. Documentation
- ADR-0017 — hall editor architecture (stack, REST save, command model).
- `docs/ARCHITECTURE.md` — JS toolchain and REST sections.
- `README.md` / `AGENTS.md` — how to build and test JS.
- Status: 07 → DONE, 08 → READY; `MASTER.md` current phase → 08.

## Out of Scope
Multi-select, z-order, locking, touch/tablet editing (ADR-0009, later);
assigning templates to events and seat rows (08); public map (10); public
REST API (11); autosave and collaborative editing.

## Acceptance Criteria
- All CI jobs green, including the new JS job and multisite.
- PHPCS, PHPStan, ESLint and `tsc` clean.
- No layout is stored without passing `Hall_Layout` validation; a crafted
  REST request cannot bypass it, change another site's template or overwrite a
  newer version.
- Every MVP editor feature of requirement 04 works with mouse and keyboard.
- The Edit Hall screen still works without JavaScript.

## Validation
- Green CI run; full diff review.
- Security review: REST permission callbacks, nonce, payload size, IDOR across
  sites, lost updates, XSS in labels rendered by React and in error messages.
- Accessibility review: keyboard-only walkthrough, focus, live region,
  contrast, non-color states.
- Multisite review: REST on sub-sites resolves only that site's templates.

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, ADR, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch, pushed, CI green

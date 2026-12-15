# ADR-0017 — Hall Editor Architecture

## Status
Accepted

## Context
Phase 07 adds the visual hall editor on top of the layout document of
ADR-0016. ADR-0009 limits the MVP scope (desktop, tables with seat counts,
standalone seats, labels and areas). The editor needs a JS stack, a way to save
and a place in the admin. The decisions were answered on 2026-12-09.

## Decision
- **Stack**: TypeScript in `assets/src/hall-editor/`, built by
  `@wordpress/scripts` (`npm run build` → `build/`, gitignored). UI with
  `@wordpress/element` (React) and `@wordpress/components`, loaded as WordPress
  script dependencies from `build/hall-editor.asset.php` (no bundled React, no
  CDN). Tests run with Vitest via `wp-scripts test-unit-js` (the
  `@wordpress/scripts` 36+ default; the phase file said Jest).
- **Saving**: `GET` and `PUT /skaut-dance-events/v1/hall-templates/{id}/layout`
  (`Infrastructure\Rest\Hall_Layout_Controller`). `PUT` takes
  `{layout, version}` and calls `Hall_Template_Service::replace_layout`, so the
  server validates the whole document again (ADR-0003). Answers: 200
  `{version, seat_count, table_count}`, 400 malformed body, 401/403 without
  `sd_manage_halls`, 404 unknown ID (per site), 409 stale version, 413 body over
  1 MiB, 422 `{error, path}` from `Invalid_Hall_Layout`. Cookie authentication
  uses the core `wp_rest` nonce that `apiFetch` sends.
- **Explicit save**: a Save button and Ctrl/Cmd+S; a `beforeunload` warning
  while there are unsaved changes. On 409 the editor keeps the user's work and
  offers to load the saved layout instead; nothing is merged automatically.
- **Edit model**: every change is a pure function from layout to layout
  (`operations.ts`); history keeps up to 100 snapshots, and consecutive edits
  of the same field merge into one undo step. The client mirrors the server's
  validation and seat placement (`layout.ts`) only for immediate feedback;
  `tests/Fixtures/table-seats.json` is checked by both PHPUnit and Vitest so
  the seat positions cannot drift.
- **Placement**: the editor replaces the static preview on the Edit Hall screen
  (`#sde-hall-editor`, with the layout in `data-layout`). Without JS, without a
  build or below 782 px wide the static preview of phase 06 stays.
  `Admin\Hall_Editor_Assets` enqueues only on that screen, only for
  `sd_manage_halls` and only when the build exists.
- **Accessibility**: objects are focusable SVG groups with names; arrow keys
  move, R rotates, Delete removes, Ctrl+Z/Y undo/redo; every value can also be
  set in the properties panel; saves and errors are announced in a live region.

## Alternatives
- Saving through the existing admin-post form: no way to report the path of a
  validation error or a conflict without a page reload.
- Autosave: hides conflicts and creates many versions; rejected for the MVP.
- A separate editor screen or a bundled canvas library: more code and a second
  copy of React for no MVP need.

## Consequences
- Development needs Node (`.nvmrc`) and `npm ci`; CI has a JS job (ESLint, type
  check, Vitest, build). A release package must contain `build/`; `git archive`
  alone ships without the editor (the static preview still works).
- Seat placement exists in PHP and TS; the shared fixture guards it.
- Request tests run as integration tests (`rest_do_request`), because the
  controller needs WordPress REST classes; they bypass the cookie nonce, which
  core enforces.

## Related Requirements
- `docs/requirements/04-halls-and-layout.md`

## Related Phases
- `docs/phases/07-hall-editor.md`

# Phase 10 — Public Hall Map

## Objective
Show an event's hall on a public page: a read-only, server-rendered map with
the ticket type, price and availability of every seat, a legend and an
accessible summary, touch pan/zoom, placed with a block. Selecting seats (13),
reservations (12) and the REST API (11) come later.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/15-public-frontend-and-theming.md`
- `docs/requirements/13-accessibility-and-performance.md`
- `docs/requirements/04-halls-and-layout.md`
- `docs/requirements/03-events.md` (statuses, sales window)

Relevant ADRs: ADR-0001, ADR-0003, ADR-0014 (event lifecycle), ADR-0015
(public frontend theming, amended), ADR-0016 (layout format), ADR-0018 (event
hall snapshot), ADR-0019 (ticket types).

Also inspect `Admin\Hall_Layout_Preview`, `Domain\Hall\Event_Hall`,
`Ticket_Type::is_on_sale()`, `Hall_Editor_Assets` and the JS build of phase 07.

## Decisions (2026-12-10)
- **Scope**: display only — seats with type, price and state, legend,
  pan/zoom. No clicking or selection yet (phase 13).
- **Which event**: chosen explicitly with a select in the block. No automatic
  "current event".
- **Visibility**: Sales Open and Sales Paused show the map with a sales
  message (not started yet / paused / ended, from the sales window); Closed
  shows it as "sales have ended". Draft, Preparing and Archived show only
  "This event is not available." — nothing about the event leaks.
- **Blocks only** (product owner): the plugin registers no shortcodes; every
  public part is a block. Requirement 15 and ADR-0015 are amended accordingly.
- Recorded as ADR-0020.

## Deliverables

### 1. Public read model
- `Application\Frontend\Public_Hall_Map` (query service): for an event ID
  returns null when the event is not public, otherwise the event, its hall
  layout, the public ticket types and per seat its state:
  - **available** — the seat has a ticket type that is public, active and on
    sale now (`Ticket_Type::is_on_sale`);
  - **unavailable** — no type, a hidden or inactive type, or outside the sales
    window. *Reserved* and *sold* are added by phases 12 and 15.
- Counts of available seats per type and standing capacity for the summary.
- One query each for event, hall, seats and types (no N+1); nothing cached
  (live availability later, requirement 13).

### 2. Rendering and templates
- Templates in `templates/` overridable from the theme
  (`<child or parent theme>/skaut-dance-events/<name>.php`) through a small
  `Frontend\Templates` loader; template names and variables documented as a
  public contract (ADR-0015).
- `hall-map.php`: event heading data, sales message, SVG map (seats as
  shapes with `data-state`, state also told by shape/pattern and text, not
  colour alone), legend, and an accessible summary table (type, price, whole
  table price, available seats or standing tickets). Every value escaped.
- `unavailable.php`: the "not available" message.
- Filter `skaut_dance_events_hall_map_labels` for the state labels.

### 3. Block
- Dynamic block `skaut-dance-events/hall-map` (`block.json`, server render,
  `apiVersion` 3) with an event select in the inspector (events listed for
  users who can edit posts; the public output decides visibility on the
  server) and a server-side preview in the editor. Works in block and classic
  themes (block content in posts and pages).
- No shortcode.
- Front-end assets (`build/hall-map.*`, CSS) declared in `block.json`
  (`viewScript`, `style`), so WordPress loads them only where the block
  renders.

### 4. Styles and interaction
- CSS with `--sde-*` custom properties chained to `--wp--preset--*` and
  neutral fallbacks, `:where()` selectors, `sde-` BEM classes, no
  `!important`; seat state colours as custom properties; a visible focus
  outline of its own.
- Small TypeScript module: drag to pan, pinch and buttons (+, −, reset) to
  zoom, keyboard on the buttons; without JS the map scales to the container.
  No new runtime dependency.
- Responsive from 320 px; the summary table stays usable on phones.

### 5. Tests (CI)
- Unit: seat state rules (no type, hidden, inactive, outside the type and
  event window), counts.
- Integration: visibility per event status, the rendered map (states,
  prices, escaping of names and labels), template override from a theme
  directory, block registration and render callback, unknown and other-site
  event IDs, no shortcode registered, no data of non-public events.
- JS (Vitest): pan/zoom math (clamping, zoom around a point).

### 6. Documentation
- ADR-0020 — public hall map (visibility, seat states, templates contract).
- Requirement 15 and ADR-0015 amended: blocks only, no shortcodes.
- `docs/ARCHITECTURE.md` — frontend section; README: block and template
  overrides.
- Status: 10 → DONE, 11 → READY; `MASTER.md` current phase → 11.

## Out of Scope
Seat selection, cart and checkout (13–14); reservations, reserved and sold
states (12, 15); REST API (11); event overview listing several events;
caching; shortcodes; visual checks on the reference themes beyond a manual
note (27–28).

## Acceptance Criteria
- All CI jobs green, including multisite.
- PHPCS, PHPStan, JS lint/type check/tests clean.
- A non-public event reveals nothing but the "not available" message.
- Seat states are understandable without colour and to screen readers.
- The map looks native with no custom CSS on a default block theme.

## Compatibility and Tests
The supported runtime is **WordPress 7.0+ and PHP 8.3+**. Every change of
behavior has automated tests compatible with the minimum versions.

## Definition of Done
- implementation complete, tests and static analysis passing in CI
- security and Multisite reviewed
- documentation and ADR-0020 written, status updated, master phase advanced
- no unrelated changes; diff reviewed; committed on a feature branch

## Completion Report
Report:
1. implementation
2. changed files
3. tests/results
4. static analysis
5. security considerations
6. ADRs
7. limitations
8. exact next phase

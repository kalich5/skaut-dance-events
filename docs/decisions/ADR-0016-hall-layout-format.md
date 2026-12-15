# ADR-0016 — Hall Layout Format and Template Model

## Status
Accepted

## Context
Requirement 04 describes halls with tables, seats and other objects but not how
a layout is stored, how seats relate to tables, or how layouts move between
sites. The visual editor (phase 07), event snapshots (phase 08) and the public
map (phase 10) all depend on one stable format.

## Decision
Answered 2026-12-09:
- **One versioned JSON document per template** (`schema` 1) in
  `sd_hall_templates.layout`, validated on the server by `Domain\Hall\Hall_Layout`
  before every store and again when loaded. The canonical form (`to_array()`)
  is what is stored and exported.
  - Root: `schema`, `width`, `height` (100–10 000, integers; 1 unit = 1 cm
    suggested), `grid` (1–500), `objects` (≤ 1000).
  - Object: `id` (`[a-z0-9-]`, ≤ 32, unique), `type`, `x`, `y`, `width`,
    `height` (integers, inside the canvas), `rotation` (0–359, default 0),
    optional `label` (≤ 50).
  - Types: `table` (`shape` round/rect, unique `number`, `seats` 1–30, optional
    `seat_labels` {seat → label}, `disabled_seats` [seat]), `seat` (required
    `label`, optional `row`; row + label unique), `label` (`text`), `stage`,
    `dance_floor`, `bar`, `area`, `blocked_area`, `decoration`.
  - Unknown keys or types, wrong JSON types, duplicates and objects outside the
    canvas are rejected with a document path (`objects.3.seats`) and a stable
    error code; nothing is silently fixed.
- **Tables carry a seat count**; seats are placed automatically
  (`Domain\Hall\Table_Seats`): around a circle starting at the top, or evenly
  along the rectangle perimeter, clockwise, in the table's unrotated frame.
  At least one seat of a table stays enabled.
- **Seats become rows only in the event snapshot** (phase 08). Changing or
  deleting a template never affects events; `seat_count` is stored only for
  listings.
- **Import/export**: export wraps the layout as
  `{"format":"skaut-dance-events/hall-template","version":1,"name",…,"layout"}`;
  import accepts that or a bare layout document, at most 1 MB, `.json` only,
  read once and never stored as a file. JSON depth is limited to 16.
- **Service shape**: `Hall_Template_Service::update()` changes name,
  description and canvas size together (one form); `replace_layout()` is the
  entry point for the phase 07 editor. Both use the optimistic-locking pattern
  of ADR-0014.

## Alternatives
Normalised tables for objects and seats (many writes per editor save, harder
import/export); free-form seats only (no table semantics for whole-table
purchase, ADR-0004); storing raw editor state without validation (unsafe,
unstable for snapshots).

## Consequences
The phase 07 editor saves whole documents and must keep IDs stable. Phase 08
expands tables into seat rows with `Table_Seats` so seat numbering matches the
preview. A future schema 2 needs an explicit upgrade path; documents with
another `schema` are refused today.

## Related Requirements
04

## Related Phases
06, 07, 08, 10

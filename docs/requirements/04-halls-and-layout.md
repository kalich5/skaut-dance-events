# Requirement 04 — Halls and Layout

Reusable hall templates may contain tables, seats, stage, dance floor, bar, areas,
blocked areas, labels and decorative objects.

Event halls are independent snapshots.

The visual editor is SVG-based (see ADR-0009).

MVP editor features:
add, delete, move, resize, rotate, duplicate, zoom, pan, grid with snapping,
properties panel, undo and redo, and keyboard alternatives for selecting, moving
and editing objects. Target: desktop browsers.

Deferred (future extension): multi-select, z-order, locking, editing on
tablet/mobile.

The public hall map (customer side) must still support desktop/tablet/mobile and
touch pan/zoom. Use non-color-only states everywhere.

Never allow layout changes to corrupt historical order data.

## Template model (decided 2026-12-09, phase 06, ADR-0016)
- A template stores its layout as one versioned JSON document (schema 1):
  canvas size, grid and a list of objects with integer coordinates, size and
  rotation.
- Tables have a shape, a unique number and a seat count; seats are placed
  around them automatically and can be relabelled or disabled one by one.
  Standalone seats are separate objects with unique labels.
- Every layout is validated on the server before it is stored, including JSON
  imports. Templates can be exported and imported as JSON files.
- Seats become database rows only in the event snapshot (phase 08); deleting
  or changing a template never affects events.

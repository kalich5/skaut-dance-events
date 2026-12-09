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

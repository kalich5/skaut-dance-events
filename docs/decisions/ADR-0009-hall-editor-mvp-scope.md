# ADR-0009 — Hall Editor MVP Scope

## Status
Accepted

## Context
Requirement 04 listed a full-featured SVG editor (multi-select, z-order, locking,
touch editing, ...), making phase 07 the riskiest phase.

## Decision
MVP editor: add, delete, move, resize, rotate, duplicate, zoom, pan, grid with
snapping, properties panel, undo/redo and keyboard alternatives, on desktop.
Multi-select, z-order, locking and tablet/mobile editing are deferred. The public
hall map remains responsive with touch pan/zoom.

## Alternatives
Full scope in MVP (longest, riskiest), or form-based editing with SVG preview only
(fastest, less usable).

## Consequences
The editor's data model and command/undo architecture must allow adding the
deferred features without changing the stored layout format.

## Related Requirements
04, 13

## Related Phases
06, 07, 10, 28

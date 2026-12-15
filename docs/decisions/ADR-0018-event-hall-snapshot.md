# ADR-0018 — Event Hall Snapshot

## Status
Accepted

## Context
Requirements 02 and 04 say an event gets an independent copy of a hall
template, and later template changes must never modify an existing event or
corrupt order data. ADR-0016 stores templates as one JSON document and expands
table seats only in the snapshot. Reservations, whole-table purchase (ADR-0004)
and orders need seats they can reference and lock. The decisions were answered
on 2026-12-10.

## Decision
- **Storage** (migration 3): `sd_event_halls` holds one row per event with the
  canonical layout JSON, the source template ID (no foreign key — the template
  may be deleted), its name and version, and the seat and table counts.
  `sd_event_seats` holds one row per sellable seat: `seat_key`, `object_id`,
  `table_number`, `seat_number`, `seat_row`, `label`; unique
  (`event_id`, `seat_key`). There are no table rows: a table is the group of
  seats with the same `object_id`.
- **Seat keys**: `<table object id>:<seat number>` for table seats and the
  object ID for standalone seats. Seats are expanded with `Table_Seats`, so the
  numbering matches the editor and the preview. Disabled table seats are not
  stored.
- **When**: a hall can be assigned, loaded again from a template or removed
  only while the event is Draft or Preparing (`Event_Status::allows_hall_change`).
  From Sales Open on it is locked, also after returning to Sales Paused.
- **No direct editing**: changes are made in the template and loaded again.
  The edit screen shows when the template changed since the copy; nothing is
  synchronised automatically.
- **Atomic write**: `Wpdb_Event_Hall_Repository::replace` runs in a database
  transaction (`Infrastructure\Database\Wpdb_Transaction`, the plugin's first).
  It first increments the event version with
  `WHERE id AND version AND status IN (draft, preparing)`, which also locks the
  event row; then it deletes the old hall and seats and inserts the new ones.
  Any failure rolls everything back, the version bump included. Because event
  status changes match the version too (ADR-0014), a status change and a hall
  change made on the same stale view cannot both succeed.
- **Event deletion** (Draft/Preparing only) removes the hall and seats right
  after the event row. This runs outside a transaction: event IDs are never
  reused, so a failure could only leave unreachable rows. (The phase file
  planned one transaction; this is simpler with the same guarantee for users.)
- **Permissions**: assigning belongs to the event, so it needs
  `sd_manage_events`; forms carry a nonce bound to the action and event and the
  loaded event version.

## Alternatives
- Only a JSON copy: less code now, but reservations could not lock seat rows.
- Separate table rows: not needed while a table is just its seats; can be added
  when ticket types need per-table data (phase 09).
- Editing an event's hall directly with the editor: a second save path and more
  tests for no MVP need.
- Allowing changes until the first order: depends on phases 12–15 and makes
  the rule harder to explain.

## Consequences
- Reservations and orders (phases 12–15) reference `sd_event_seats.id` and lock
  those rows; whole-table operations select by (`event_id`, `object_id`).
- Integration tests run `replace` inside a savepoint (`Savepoint_Transaction`),
  because START TRANSACTION would commit the test suite's own transaction;
  `Wpdb_Transaction` itself is tested on a temporary table.
- The event list loads each event's hall row (20 per page) for the hall column.

## Related Requirements
02, 04, 07

## Related Phases
08, 09, 10, 12

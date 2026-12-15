# Phase 08 — Event Hall Snapshot

## Objective
Assign a hall template to an event as an independent snapshot: a copy of the
layout plus one database row per sellable seat. Later template changes or
deletion never touch the event. The seat rows are the foundation for
reservations, whole-table purchase and orders (phases 09–15).

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/02-domain-model.md`
- `docs/requirements/04-halls-and-layout.md`
- `docs/requirements/07-reservations.md` (seats and whole tables are locked later)

Relevant ADRs: ADR-0001, ADR-0002, ADR-0003, ADR-0004, ADR-0011, ADR-0014
(event lifecycle, optimistic locking), ADR-0016 (layout format, `Table_Seats`).

Also inspect `Domain\Event`, `Event_Service`, `Events_Screen`, `Event_Actions`,
the hall template code of phases 06–07 and their tests.

## Decisions (2026-12-10)
- **Storage**: a copy of the layout JSON per event plus seat rows
  (`sd_event_halls` + `sd_event_seats`). No separate table rows; a table is the
  group of seats with the same `object_id`.
- **When**: a hall can be assigned, replaced from a template or removed only
  while the event is Draft or Preparing. From Sales Open on it is locked.
- **Editing**: no direct editing of an event's hall. Changes are made in the
  template and loaded into the event again (only before sales).
- Recorded as ADR-0018.

## Deliverables

### 1. Schema (migration 3)
- `sd_event_halls`: `event_id` (PK), `template_id` (nullable, no FK — the
  template may be deleted later), `template_name`, `template_version`,
  `layout` (LONGTEXT, canonical JSON), `seat_count`, `table_count`,
  `created_at`.
- `sd_event_seats`: `id`, `event_id`, `seat_key` (`t1:3` for table seats, `s1`
  for standalone seats; from object IDs and seat numbers), `object_id`,
  `table_number` (nullable), `seat_number` (nullable), `row` (nullable),
  `label`; unique (`event_id`, `seat_key`), key (`event_id`, `object_id`).
- Only sellable seats become rows: disabled table seats are left out.
- Both tables per site; dropped with the site and on uninstall like the others
  (ADR-0011).

### 2. Domain and application
- `Domain\Hall\Event_Hall` (snapshot value: layout, source, counts) and
  `Event_Seat`; `Event_Hall::from_template()` expands seats with `Table_Seats`
  so numbering matches the editor and preview.
- `Application\Hall\Event_Hall_Service`: `assign( event_id, event_version,
  template_id )` (also used to replace), `remove( event_id, event_version )`,
  `get( event_id )`.
- Rules: the event must exist on this site and be Draft or Preparing;
  the template must exist; the event version must match (conflict otherwise).
- Atomic write (first transaction in the plugin): bump the event version with
  `WHERE id AND version AND status IN (draft, preparing)`, then replace the
  hall row and all seat rows. If the event changed or left Preparing in the
  meantime, nothing is written and a conflict is reported. A concurrent
  status change to Sales Open therefore either sees the new version and fails,
  or wins and the assignment fails.
- Deleting an event (Draft/Preparing only) also deletes its hall and seats in
  the same transaction.

### 3. Admin
- Event edit screen, section "Hall": current snapshot (template name, version
  it came from, seats and tables, static preview with `Hall_Layout_Preview`),
  a template select with "Assign hall" / "Load again from template" and
  "Remove hall", each with nonce and the loaded event version. Locked sections
  show why (sales opened).
- Requires `sd_manage_events` (assignment belongs to the event) and reading
  templates; no new capability.
- Event list: a column with the hall name and seat count.
- A notice when the source template changed after the snapshot (version
  differs) — informational only, nothing changes automatically.

### 4. Tests (CI)
- Unit: seat expansion (keys, numbers, labels, disabled seats left out,
  standalone seats), status rules, conflict on stale version, template missing.
- Integration: migration 3 (single site and per site), assign/replace/remove
  round trip, template change or deletion does not change the event,
  replacing removes old seats, locked from Sales Open on, stale version
  refused with nothing written, transaction rollback on a failed seat insert,
  event deletion removes hall and seats, admin handlers (nonce, capability,
  version), multisite isolation (template and event IDs of another site do not
  resolve), uninstall/site deletion drops the tables.

### 5. Documentation
- ADR-0018 — event hall snapshot (storage, seat keys, lock rule, transaction).
- `docs/ARCHITECTURE.md` — event hall section, migration 3.
- Status: 08 → DONE, 09 → READY; `MASTER.md` current phase → 09.

## Out of Scope
Ticket types and prices per seat or table (09); public map (10); public REST
API (11); reservations and seat locking (12); editing an event's hall
directly; several halls per event; automatic sync with the template.

## Acceptance Criteria
- All CI jobs green, including multisite.
- PHPCS, PHPStan clean.
- An event's seats never change after sales open, and never because a
  template changed.
- Assignment and the event status change cannot both succeed on a stale view.
- No partial snapshot can be stored.

## Compatibility and Tests
The supported runtime is **WordPress 7.0+ and PHP 8.3+**. Every change of
behavior has automated tests compatible with the minimum versions.

## Definition of Done
- implementation complete, tests and static analysis passing in CI
- security and Multisite reviewed
- documentation and ADR-0018 written, status updated, master phase advanced
- no unrelated changes; diff reviewed; committed on a feature branch

## Completion Report
Implementation, changed files, tests/results, static analysis, security
considerations, ADRs, limitations, exact next phase.

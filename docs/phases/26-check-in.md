# Phase 26 — Check In

## Objective
Implement check-in foundation and duplicate protection.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/10-check-in.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- A "Check-in" admin screen made for phones, no JS: search, then a
  Check in button per ticket (one request per action).
- Only tickets of paid orders can be checked in; unpaid or cancelled ones
  are shown with a warning. Paying at the door: an order manager marks the
  order paid first.
- Also: undo a check-in, a check-in CSV export, "Checked in X / Y" on the
  Overview.
- To be recorded as ADR-0035.

## Detailed Scope
- Table `sd_checkins` (migration 0011): `order_item_id` PRIMARY KEY (one
  check-in per ticket; the key is the duplicate-scan protection),
  `event_id`, `checked_in_at`, `operator` (user ID). Undo deletes the row and
  writes an entry to `sd_checkin_log` (item, action check_in/undo, operator,
  time) so who did what stays traceable.
- `Application\Checkin\Checkin_Service`: `check_in(item, operator)` —
  ticket must exist, order must be paid; a second check-in fails with
  "already checked in at <time> by <user>" (INSERT on the primary key, no
  race); `undo(item, operator)`.
- Screen `Checkin_Screen` (`sd_manage_checkin`): event select (default the
  event of today/nearest), one search field matching attendee name, buyer
  name, VS or seat/table (min. 2 characters, max. 50 results), a row per
  ticket with state and a button; POST + nonce per ticket, PRG redirect back
  to the same search with a clear success/error message. Large touch
  targets, readable on 360 px.
- The check-in architecture keys on the ticket (order item) ID, so a future
  QR code only needs to carry a signed item ID (like ADR-0031).
- Export `checkin` (ADR-0034 action): ticket, attendee, buyer, VS, seat,
  order status, checked in at, operator.
- Overview card "Checked in X / Y" (Y = tickets of paid orders).
- Uninstall drops the new tables; multisite per site as before.

## Tests
- Unit: service rules (unpaid, cancelled, duplicate, undo).
- Integration: search by each field, check-in and duplicate, undo and log,
  capability and nonce, export, overview count, multisite isolation.

## Out of scope here
QR/PDF tickets and scanning, offline mode.

## Implementation Rules
- Follow the established architecture.
- Keep business logic testable.
- Respect WordPress Multisite isolation.
- Add tests for important behavior.
- Never trust client-side business values.
- Do not introduce hidden dependencies.
- Document consequential decisions as ADRs.

## Out of Scope
Do not implement later phases except for minimal foundations explicitly required
by this phase.

## Compatibility and Tests

The supported runtime is **WordPress 7.0+ and PHP 8.3+**.

If this phase changes executable behavior, add or update automated tests. Tests
must remain compatible with the minimum supported versions.

When useful, inspect the existing **Skaut Documents** repository/tests for proven
WordPress testing patterns, fixtures, bootstrap and CI techniques. Use it only as
a reference; do not add it as a runtime dependency.

## Validation
Run applicable:
- PHPUnit
- PHPStan
- PHPCS/WPCS
- JS/TS lint/build
- security checks

Review the complete Git diff.

## Definition of Done
- implementation complete
- tests passing
- static analysis passing
- security reviewed
- Multisite reviewed where relevant
- documentation updated
- ADRs updated where relevant
- implementation status updated
- master current phase advanced
- no unrelated changes
- diff reviewed
- committed on a feature branch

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

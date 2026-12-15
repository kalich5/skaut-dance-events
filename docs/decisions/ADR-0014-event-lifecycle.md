# ADR-0014 — Event Lifecycle

## Status
Accepted

## Context
Requirement 03 listed event states without transitions, without saying whether
Sold Out is stored, how the sales window relates to the state, or when an event
may be deleted (audit gap G1). Several admins can edit the same event at once.

## Decision
Answered 2026-12-09:
- Stored statuses and transitions (linear with returns):
  Draft → Preparing; Preparing → Draft | Sales Open;
  Sales Open → Sales Paused | Closed; Sales Paused → Sales Open | Closed;
  Closed → Archived | Sales Paused; Archived → Closed.
  Enforced by `Domain\Event\Event_Status`.
- **Sold Out is derived** from availability (phases 06–10), never stored.
- **Sales window** (`sales_start`, `sales_end`, optional) is a condition of
  selling, not a status change: tickets sell only when the status is Sales Open
  and now is inside the window (`Event::is_on_sale`). No cron.
- **Deletion** only in Draft and Preparing, before any order can exist; later
  events are closed or archived. The delete query also checks the status, so a
  concurrent status change cannot slip through.
- **Optimistic locking**: each event row has `version`; updates and deletes
  match `id` and the version the editor loaded, and a mismatch is reported as a
  conflict instead of overwriting.
- Times are stored in UTC (`DATETIME`) and entered/shown in the site timezone.

## Alternatives
Free transitions between all statuses (simpler, but allows reopening archived
sales by mistake); storing Sold Out (needs syncing with every order);
cron-driven status changes at the sales window (extra moving part, timing
drift); soft delete in any status (keeps clutter, unclear with orders).

## Consequences
Order and reservation phases must call `Event::is_on_sale()` and check
availability inside their transactions. Events with orders can never be
deleted, only archived. Edit screens must carry the loaded version.

## Related Requirements
03

## Related Phases
05, 07, 10

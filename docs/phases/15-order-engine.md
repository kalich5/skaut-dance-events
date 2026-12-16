# Phase 15 — Order Engine

## Objective
Implement order lifecycle and transitions.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/06-orders-and-checkout.md`
- `docs/requirements/02-domain-model.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- The event setting `auto_cancel_unpaid` (column, admin checkbox and form since
  phase 05) is now honoured by the automatic cancellation.
- Every transition is recorded in an order history table.
- Admin transitions are a service with tests only; the capability check
  (`Manage_Orders`) stays in the admin layer like for other services. Admin
  screens come in phase 21 and payments in phase 20.
- Phase 16 (variable symbols) was done in phase 14 and is merged into phase 17.
- Recorded as ADR-0025.

## Detailed Scope
**Storage** (`Migration_0007_Order_History`):
- `sd_order_history`: id, order_id, from_status NULL, to_status, actor
  (WordPress user id, NULL = system), reason (short code: `checkout`,
  `deadline_passed`, `grace_expired`, `admin_cancel`, `deadline_extended`,
  `paid`), note (≤ 500, nullable), created_at.
- Checkout (phase 14) writes the first row (`NULL → pending_payment`, `checkout`)
  in its transaction.
- `sd_orders.grace_until` is not stored: grace = `due_at + 24 h` (constant).

**Domain / application:**
- `Order` read model (id, event, status, due_at, version, total, symbol).
- `Order_Repository`: `find`, `transition(order, target, actor, reason, note,
  expected_version, now)` with optimistic locking (`version`) and the history row
  in one transaction; cancelling deletes the order's `sd_sold_seats` rows so
  seats and standing capacity come back (standing is already counted only for
  orders not cancelled).
- `Order_Service`:
  - `cancel(order, version, note)` — Pending/Overdue/Paid → Cancelled;
  - `extend(order, version, new_due_at)` — Pending/Overdue → Pending Payment with
    a new `due_at` in the future (deadline extension; history `deadline_extended`);
  - `mark_paid(order, version, note)` — Pending/Overdue → Paid (manual; phase 20
    reuses it for matching).
  - Concurrent modification → `Concurrent_Modification`; illegal transition →
    `Invalid_Order_Transition`.
- `Order_Expiry` job (`Order_Service::expire(now)`), system actor:
  - Pending Payment with `due_at <= now` → Overdue;
  - Overdue with `due_at + 24 h <= now` and event `auto_cancel_unpaid` → Cancelled
    (`grace_expired`), seats released;
  - in batches (100) with row locks and status re-check, so a payment matched at
    the same moment wins or loses cleanly (`version`).
- WP-Cron hook `skaut_dance_events_order_expiry` every 5 minutes (same pattern
  and schedule as `Reservation_Cleanup`), unscheduled on deactivation.
- No customer email yet (phase 18 hooks into the history).

## Tests
- Unit: service permission checks, transition rules, extension in the past
  rejected, expiry selection rules with a fake repository and fixed clock.
- Integration: checkout writes history; overdue after due; cancel after grace
  releases a seat (it can be reserved again) and standing capacity; event with
  auto-cancel off stays Overdue; stale version → conflict; paid order is never
  auto-cancelled; admin cancel of a paid order; multisite: the job on one site
  touches only its orders.

## Out of scope here
Admin order screens, guest order link, emails, payment import/matching, refunds.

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

# ADR-0025 — Order Lifecycle Engine

## Status
Accepted

## Context
ADR-0006 defines the order statuses and transitions. Phase 15 implements them.
The product owner decided on 2026-12-16: honour the event setting that keeps
unpaid orders, record every transition, and provide admin transitions as a
service only (screens in phase 21, payment matching in phase 20).

## Decision
- **History** (`Migration_0007_Order_History`, `sd_order_history`): one row per
  status change with the previous and new status, actor (WordPress user, NULL
  for the system), reason code (`checkout`, `deadline_passed`,
  `grace_expired`, `admin_cancel`, `deadline_extended`, `paid`), optional note
  and time. Checkout writes the first row in its transaction.
- **Changes** go through `Order_Repository::change`: one transaction with an
  optimistic lock on `version` (`UPDATE … WHERE version = ?`), the history row
  and, for a cancellation, deleting the order's sold seats. Standing tickets are
  already counted only for orders that are not cancelled.
- **`Order_Service`**: `cancel` (also a paid order), `mark_paid`, `extend` (new
  deadline in the future; Overdue becomes Pending Payment) and `expire`.
  Capability checks (`Manage_Orders`) stay in the admin layer, like the other
  services.
- **Expiry**: `Order_Expiry` runs every five minutes on each site (WP-Cron,
  removed on deactivation and uninstall). Pending Payment at or past `due_at`
  → Overdue; Overdue at or past `due_at + 24 h` → Cancelled when the event's
  `auto_cancel_unpaid` is on. Batches of 100; an order changed meanwhile (e.g.
  paid) fails the version check and is skipped, so a payment never gets
  cancelled by a race.
- The grace period is derived from `due_at`, not stored; extending the
  deadline moves both.

## Consequences
- Customer emails about overdue and cancelled orders hook into these changes
  in phase 18.
- If WP-Cron does not run, orders stay in their status longer; nothing is lost.

## Related Requirements
06, 08, 09

## Related Phases
15, 18, 20, 21

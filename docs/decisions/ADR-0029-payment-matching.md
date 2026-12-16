# ADR-0029 — Payment Matching

## Status
Accepted (extends ADR-0007)

## Context
Phase 19 imports incoming payments as `unmatched`. Requirement 08 and ADR-0007
define when a payment may pay an order. The product owner decided on
2026-12-16: match right after an import plus a "Match again" button, let
partial payments add up, and give the Payment Manager three manual actions.

## Decision
- **Statuses**: `unmatched`, `matched`, `needs_review` with a reason
  (`unknown_symbol`, `wrong_currency`, `late`, `duplicate`, `partial`,
  `overpaid`), `resolved`. Migration 10 adds `review_reason`, `resolved_by`,
  `resolved_at`, `note`.
- **Automatic** (`Payment_Matcher`): by variable symbol. The order becomes Paid
  only when the currency matches, the order is Pending Payment or Overdue and
  this payment plus the order's earlier partial payments equal the total;
  then all of them become `matched`. Anything else is flagged and linked
  where an order exists, without changing the order. Runs after every
  confirmed import and on "Match again" (unmatched, unknown symbol and partial
  payments); a re-run changes nothing.
- **Atomicity**: `Order_Repository::change()` takes extra statements that run
  in the same transaction, so the order change, its history row, the paid
  email and the payment status commit together. Payment updates check the
  status they were loaded with; a concurrent change rolls back and the
  payment is tried again later.
- **Manual** (Payments screen, `sd_manage_payments`, nonce): link and mark
  paid (note required when the amounts differ; only Pending Payment or
  Overdue orders), link without changing the order, resolve with a required
  note. The payment keeps the user, time and note; an order change goes to
  the order history with the user and note.

## Consequences
- Refunds stay outside the plugin; a resolved payment only records them.
- Payment matching never restores a cancelled order.

## Related Requirements
06, 08

## Related Phases
20, 21

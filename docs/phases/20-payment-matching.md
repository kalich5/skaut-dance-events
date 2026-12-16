# Phase 20 — Payment Matching

## Objective
Implement automatic/manual payment matching.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/08-payments.md`
- `docs/requirements/06-orders-and-checkout.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Matching runs right after an import is confirmed; a "Match again" button
  retries payments without an order (e.g. the order was placed later).
- Partial payments add up: a payment lower than the outstanding amount is
  linked and flagged; when the linked payments equal the order total, the
  order becomes Paid automatically.
- A Payment Manager has three actions on a flagged payment: link to an order
  (by VS) and mark it paid, link without changing the order, resolve with a
  note (e.g. returned outside the plugin). Every action is recorded.
- To be recorded as ADR-0029 (extends ADR-0007).

## Detailed Scope
**Statuses** of `sd_payments.status`: `unmatched` (just imported),
`matched` (applied to an order), `needs_review` with a reason, `resolved`
(closed manually with a note). Migration 10 adds `review_reason`,
`resolved_by`, `resolved_at`, `note` (short).

**Automatic matching** (`Payment_Matcher`, Application, testable with
in-memory repositories), per payment in VS order, in one transaction with the
order change (version check, so a concurrent admin change wins):
- VS identifies no order → `needs_review` / `unknown_symbol`;
- currency differs → `wrong_currency` (linked);
- order Cancelled → `late` (linked);
- order already Paid → `duplicate` (linked);
- Pending Payment or Overdue: sum of linked payments incl. this one
  - equals the total → this and the earlier partial payments `matched`, order
    → Paid (history actor 0 = system, reason `paid`; the paid email follows);
  - lower → `needs_review` / `partial` (linked);
  - higher → `needs_review` / `overpaid` (linked).
- "Match again" retries `unmatched` and `unknown_symbol` payments.

**Manual actions** (Payments screen, `sd_manage_payments`, nonce, versions):
- link to the order with a given VS and mark it paid (allowed from Pending
  Payment or Overdue; note required when the amounts differ);
- link to an order without changing it;
- resolve with a required note.
Each sets `resolved_by/at` and `note`; order changes go to the order history
with the user and note.

**Screen**: status filter (all, needs review), reason labels, order VS and
status in the list, an action form per flagged payment.

## Tests
- Unit: every matching rule, partial payments adding up, idempotent re-run.
- Integration: import → order Paid and paid email queued; late, over-,
  under-payment and unknown VS flagged without order change; manual actions
  with capability, nonce and notes; concurrent order change; multisite.

## Out of scope here
Refunds, an orders admin screen (phase 21), editing or deleting payments,
Fio API.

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

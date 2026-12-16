# Phase 21 — Order Administration

## Objective
Implement order administration.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/06-orders-and-checkout.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Admin side only. The guest order page (secret link in emails, order and
  payment details with QR, attendee names) follows as its own step right
  after this phase.
- Admin actions: cancel, extend the deadline, mark paid manually (note
  required, e.g. cash), edit buyer contact and attendee names, resend the
  order email.
- Anonymization stays in phase 30 (GDPR review).
- To be recorded as ADR-0030.

## Detailed Scope
**Orders screen** (`sd_manage_orders`):
- list (plain table like the Payments screen): VS, buyer, event, total, status, due date, created;
  filters by event and status, search by VS, name or email, paging;
- detail: buyer contact, items (ticket type, seat or table, price, attendee
  name), total, due date, status, linked payments (ADR-0029), order history
  (ADR-0025) and the emails sent (type, status, attempts, time; ADR-0027).

**Actions** (admin-post, capability + nonce + order version, PRG):
- cancel (any unpaid or paid order; note optional; seats released, email);
- extend the deadline (date in the future; Overdue → Pending Payment);
- mark paid manually (Pending Payment or Overdue; note required);
- edit contact (first and last name, email, phone; same validation as
  checkout) and attendee names (optional, max 100 chars); a history note
  records who changed it, without the old values;
- resend the order email: the queued `order_created` row is set back to
  pending (attempts reset), so the queue sends it again.

All changes go through `Order_Service`; contact edits bump the version.

## Tests
- Unit: service rules for contact and attendee edits, manual payment note.
- Integration: list filters and search, detail escaping, each action with
  capability, nonce and stale version, resend, multisite isolation.

## Out of scope here
Guest order page (next step), anonymization (phase 30), exports (phase 25),
refunds.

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

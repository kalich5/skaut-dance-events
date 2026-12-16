# Phase 30 — Gdpr Review

## Objective
Perform GDPR/privacy review and remediation.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Manual anonymization per order and per event (requirement 12).
- WordPress privacy tools: personal data exporter and eraser by email.
- Privacy policy suggestion text; anonymization recorded in the order
  history without personal data.
- To be recorded as ADR-0039.

## Detailed Scope
- **Anonymizer** (`Application\Privacy\Order_Anonymizer`): for one order,
  in one transaction, replace buyer first/last name, email and phone with
  placeholders, clear attendee names on its items, clear personal values
  in its email queue rows, mark the order `anonymized_at`; the order link
  of an anonymized order no longer shows the order. Keeps amounts, VS,
  items, states, payments and history (financial records). Refused when
  the order has a payment in Needs Review; idempotent.
- **Admin** (`sd_manage_orders`): "Anonymize" on the order detail and
  "Anonymize event" on the Overview, both POST + nonce, confirmed by
  typing the VS / event name; the event run reports how many orders were
  anonymized and which were skipped (unresolved payments).
- **History**: a history line `anonymized` with operator and time.
- **WordPress privacy tools**: the exporter returns the customer's orders
  (VS, event, status, contact, attendee names) found by email, paged; the
  eraser anonymizes them with the same rules and reports retained orders
  with the reason.
- **Privacy policy text** via `wp_add_privacy_policy_content`.
- Migration for `anonymized_at` if needed.

## Tests
- Integration: per order (fields cleared, financial data kept, history
  line, order page closed), refusal with Needs Review, event-wide run with
  skips, capability and nonce, exporter and eraser through the WordPress
  privacy API, Multisite isolation (another site's orders untouched).

## Out of scope here
Automatic retention; anonymizing bank statement rows (financial records).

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

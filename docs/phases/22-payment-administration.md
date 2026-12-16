# Phase 22 — Payment Administration

## Objective
Implement payment administration and reconciliation UI.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/08-payments.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Part A, guest order page (deferred from phases 18 and 21): an "Order" block
  on a page the admin selects in Settings; the emails link to it with a
  secret token. The link works until 30 days after the event ends. The page
  only shows the order and payment; customers cannot edit or cancel (unpaid
  orders are cancelled automatically).
- Part B, payment administration: import history, return a resolved payment
  to review, search and date filter in payments.
- To be recorded as ADR-0031.

## Detailed Scope
**A. Guest order page**
- Token: `<order id>.<HMAC-SHA256>` over the order id, variable symbol and
  creation time with a key derived from the site's `wp_salt()`. Nothing is
  stored, because queued emails are rendered later and need the link again;
  the token cannot be guessed or derived without the key (256-bit MAC,
  compared with `hash_equals`). Expiry: event end + 30 days.
- Block `skaut-dance-events/order` (server rendered, no JS): reads `?order=`
  (`sde_order`), shows the event, status, tickets with attendee names, total,
  due date and, for unpaid orders, the payment details with the QR (ADR-0026).
  An invalid or expired token shows one neutral message (no enumeration);
  `noindex`, `no-store` and `Referrer-Policy: no-referrer` on that page.
- Settings: "Order page" (page select). Emails get `{order_link}` and the
  default texts include it when the page is set.
- Rate limit on wrong tokens per IP (reuse `Rate_Limiter`).

**B. Payment administration**
- Import history: batches with file name, format, who, when and row counts.
- Return to review: a `resolved` payment goes back to `needs_review` (nonce,
  note required, recorded); a `matched` payment and order changes are not
  undone.
- Search by VS, counter-account or message, and a booking date range, with
  the existing Needs review filter.

## Tests
- Unit: token create/verify/tamper/expiry.
- Integration: block render for valid, wrong and expired tokens, no data on
  failure, rate limit, email `{order_link}`; batch list, reopen with
  capability and nonce, search and date filter; multisite: a token of another
  site fails.

## Out of scope here
Customer edits or cancellation, anonymization (phase 30), exports (phase 25).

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

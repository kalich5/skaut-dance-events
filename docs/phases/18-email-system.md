# Phase 18 — Email System

## Objective
Implement transactional email templates, sending and logging.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/09-emails.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Every email has a translatable default subject and body; the admin can
  override both per email in the plugin Settings with placeholders.
- The QR Platba code is embedded as an inline PNG when the server has the GD
  extension; otherwise the email carries the payment details without the QR.
- Emails go through a queue: sent right after the triggering change, retried
  by cron (3 attempts); every attempt is logged without the email content.
- Payment reminder 1 day before the due date; "payment received" and
  "confirmed" are one email sent when the order becomes Paid. The guest order
  link comes later with the guest order page.
- Recorded as ADR-0027.

## Detailed Scope
**Emails** (`Email_Type`): `order_created` (payment instructions),
`payment_reminder`, `overdue`, `cancelled`, `paid`.

**Triggers:**
- checkout → `order_created`;
- order history changes (ADR-0025): → Overdue `overdue`, → Cancelled
  `cancelled` (automatic or admin), → Paid `paid`; a deadline extension sends
  nothing;
- the expiry job also queues `payment_reminder` for Pending Payment orders due
  within 24 hours that have no reminder yet.

**Storage** (`Migration_0008_Emails`): `sd_email_queue` — id, order_id,
type, status (`pending`, `sent`, `failed`), attempts, next_attempt_at,
last_error (short, no addresses), created_at, sent_at; UNIQUE (order_id, type)
so an email is never queued twice. The queue row is the delivery log; content is
rendered at send time from the order, not stored.

**Sending:**
- `Email_Service` renders an email from the order, event and payment
  instructions; `wp_mail` with the configured sender (name and address in
  Settings, default the site name and admin email, never a project address),
  HTML with a plain-text alternative.
- Queue processing runs right after the request that queued (`shutdown`, own
  short batch) and in the five-minute cron; failures back off (5, 30 min) and
  stop after 3 attempts (`failed`).
- Placeholders: `{first_name}`, `{last_name}`, `{event}`, `{variable_symbol}`,
  `{amount}`, `{due_date}`, `{site}`; `{payment_details}` inserts the account,
  IBAN, amount, VS, message and the QR. Values are escaped; the admin text is
  `wp_kses_post`-filtered.
- QR PNG via the bundled library when `extension_loaded('gd')`, attached with a
  content ID (`phpmailer_init`).

**Settings:** sender name and address; per email: subject and body (empty =
default), with the list of placeholders.

## Tests
- Unit: placeholder rendering and escaping, default vs custom templates,
  reminder selection, retry/back-off rules.
- Integration: checkout queues `order_created` once; overdue/cancel/paid queue
  their emails; sending through `wp_mail` (captured with `pre_wp_mail`), failure
  retries and final `failed`; no content in the log; multisite: each site uses
  its own sender and templates.

## Out of scope here
Guest order page and link, admin email log screen (phase 21), bulk emails,
attachments other than the QR.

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

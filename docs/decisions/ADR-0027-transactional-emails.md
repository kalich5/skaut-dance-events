# ADR-0027 — Transactional Emails

## Status
Accepted

## Context
Requirement 09 lists the customer emails. The product owner decided on
2026-12-16: editable subject and body per email in Settings, the QR Platba as
an inline PNG when GD is available, a queue with retries, a reminder one day
before the due date, and one email for "payment received" and "confirmed".

## Decision
- **Emails** (`Email_Type`): `order_created`, `payment_reminder`, `overdue`,
  `cancelled`, `paid`.
- **Outbox**: `sd_email_queue` (`Migration_0008_Emails`) with UNIQUE
  (order_id, type). `Wpdb_Order_Repository` queues `order_created` at checkout
  and the status emails in `change()`, in the same transaction, so a rolled
  back order sends nothing and no email is queued twice. A deadline extension
  queues nothing.
- **Reminders**: the email job queues `payment_reminder` for Pending Payment
  orders due within 24 hours; a reminder whose order is no longer pending is
  `skipped`.
- **Sending** (`Email_Sender`): at `shutdown` of a request that queued an
  email, and every five minutes by WP-Cron, 20 at a time. Failure → retry
  after 5 and 30 minutes, then `failed`. The queue row is the log: type,
  status, attempts, times and a short error with addresses removed; content
  and recipients are not stored.
- **Content** (`Email_Templates`): translatable defaults; per-site overrides
  of subject and body (`wp_kses_post`). Placeholders `{first_name}`,
  `{last_name}`, `{event}`, `{variable_symbol}`, `{amount}`, `{due_date}`,
  `{site}`, `{payment_details}`; values are escaped. HTML with a plain-text
  alternative. Sender name and address in Settings, defaulting to the site
  name and admin email.
- **QR**: PNG via the bundled library, embedded with a content ID, only when
  the GD extension is loaded; otherwise the details without the QR.

## Consequences
- Delivery depends on the site's mail setup (`wp_mail`, SMTP plugins).
- Sending at `shutdown` can add a moment to the request that placed the
  order; the queue makes it safe to move to cron only later.
- The guest order link and an admin email log screen come later (phase 21).

## Related Requirements
09, 06, 08, 12

## Related Phases
18, 20, 21

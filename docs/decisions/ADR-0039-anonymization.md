# ADR-0039 — Anonymization and WordPress privacy tools

## Status
Accepted

## Context
Requirement 12 asks for manual anonymization per order or per event that
keeps financial records, is irreversible, needs explicit confirmation and is
refused while a payment waits for review. Product owner decisions of
2026-12-16: both scopes, the WordPress personal data exporter and eraser,
a privacy policy text, and a history line.

## Decision
- **`Wpdb_Order_Anonymizer`** (migration 0012 adds `orders.anonymized_at`):
  in one transaction it locks the order; refuses (`unresolved`) when a
  payment in `needs_review` belongs to it by order ID or VS; sets first
  name, email and phone to empty and last name to `anonymized`; clears
  attendee names; cancels pending emails and clears their errors; writes a
  history line `anonymized` (actor, time, no note); bumps the version.
  Kept: amounts, VS, items, seats, states, payments, history, check-ins.
  A second run reports `already`.
- **Effects elsewhere:** the order link stops showing the order; payment
  reminders skip anonymized orders; the order detail shows "Anonymized on
  …" and offers no actions.
- **Admin** (`Privacy_Actions`, `sd_manage_orders`): a form on the order
  detail (type the VS) and on the Overview (type the event name); POST,
  nonce per scope and ID. The event run reports how many orders were
  anonymized and lists the VS of skipped ones.
- **WordPress tools** (`Privacy_Tools`): exporter by email (orders with
  event, VS, status, contact, attendee names; 50 per page) and eraser
  (anonymizes up to 500 orders per run, retained orders reported with the
  reason). Privacy policy text through `wp_add_privacy_policy_content`.

## Consequences
- Bank statement rows (counter account, message) are financial records and
  are not changed; they may still contain the payer's name.
- Admin notes in the order history are kept as written.
- Automatic retention is not implemented (requirement 12, MVP).

## Related Requirements
06, 12

## Related Phases
30

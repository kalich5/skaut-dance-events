# ADR-0030 — Order Administration

## Status
Accepted

## Context
Orders, payments and emails exist (ADR-0025 to ADR-0029) but staff cannot see
or change orders. The product owner decided on 2026-12-16: admin side first
(guest order page next), actions cancel, extend, mark paid manually, edit
contact and attendee names, resend the order email; anonymization in phase 30.

## Decision
- **Orders screen** (`sd_manage_orders`): a list filtered by event and status
  and searched by VS, name or email (LIKE wildcards escaped), and a detail with
  buyer, items, linked payments, order history and the email log. Read through
  `Wpdb_Order_Query`, separate from the write repository.
- **Actions** (`Order_Actions`, one admin-post action): capability, a nonce
  bound to the operation and order, and the order version the admin saw.
  - cancel (any order not cancelled; optional note; seats released, email);
  - extend (`datetime-local` in the site timezone, must be in the future);
  - mark paid manually (Pending Payment or Overdue, note required);
  - edit contact (same validation as checkout) and attendee names (optional,
    max 100): one history row `details_changed` without the old values, new
    version; done in the order's transaction;
  - resend: the queued `order_created` email goes back to pending with zero
    attempts and is sent by the queue (only unpaid orders show the button).
- All state changes go through `Order_Service`.

## Consequences
- No old contact values are kept (data minimization); the history shows who
  changed the details and when.
- The guest order page and anonymization follow separately.

## Related Requirements
06, 12

## Related Phases
21, 30

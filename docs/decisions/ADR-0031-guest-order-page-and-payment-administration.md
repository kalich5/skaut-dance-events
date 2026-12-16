# ADR-0031 — Guest Order Page and Payment Administration

## Status
Accepted

## Context
Customers need to see their order and payment details after checkout
(requirements 06, 09, 12) without an account. Payment staff need the import
history, a way to undo a wrong resolution and to search payments. Product
owner decisions of 2026-12-16: an Order block on a page chosen in Settings,
the link valid until 30 days after the event, read-only for the customer;
import history, return to review, search and date filter.

## Decision
- **Token**: `<order id>.<HMAC-SHA256(site|order|variable symbol)>` keyed by
  `wp_salt('auth')`, compared with `hash_equals`. Nothing is stored: queued
  emails are rendered later and need to rebuild the link. Changing the salts
  invalidates all links (acceptable; staff can resend the email).
- **Expiry**: event end + 30 days (`Order_Link::VALID_AFTER_EVENT`).
- **Block** `skaut-dance-events/order` (server rendered, `multiple: false`):
  status, tickets with attendee names, total, and for unpaid orders the due
  date, bank details and QR. No contact data is shown. Invalid, expired or
  rate-limited links show one neutral message; wrong tokens count against
  `Rate_Limiter` per IP. Responses with a token send `no-store`,
  `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex`.
- **Settings**: "Order page"; emails get `{order_link}` (empty when no
  published page) and the default texts include it.
- **Payments**: the latest 20 imports with user and counts; a resolved
  payment can return to review with a required note (orders stay as they
  are; reason `reopened` when it had none); search by VS (exact), counter
  account or message (LIKE, wildcards escaped) and booking date range.

## Consequences
- Anyone with the link sees the order until it expires; the link must be
  treated as a secret (it is only sent to the buyer).
- Customer edits and self-cancellation are out of scope.

## Related Requirements
06, 08, 09, 12

## Related Phases
22, 30

# ADR-0038 — Security audit remediation

## Status
Accepted

## Context
Phase 29 audited the plugin against requirement 12 (report:
`docs/security/AUDIT-2026-12.md`). Product owner decision of 2026-12-16:
fix critical and high findings now, medium and low when small. None were
critical or high.

## Decision
- **Checkout locks the items it sells.** Under the reservation row lock,
  `Wpdb_Order_Repository::lock()` also locks the reservation items and
  refuses the checkout (`Seat_Taken`) unless they equal the snapshot (IDs
  and quantities). A concurrent removal can no longer oversell standing
  tickets (rule 6).
- **Emails never turn customer text into links.** The HTML body links the
  admin's own text (`make_clickable` before the values are filled in) and
  renders `{order_link}` as an explicit link; all other values are escaped
  text.
- **State changes are POST only** for order and payment actions.
- **Ticket types use `sd_manage_ticket_types`**, as the matrix says.
- **Tests:** `Capability_Matrix_Test` runs every admin action, the export
  and the hall REST permission against every role, with the expected
  capability taken from requirement 12; hostile input checks escaping,
  formula cells and the stale checkout.

## Consequences
- Open, documented in the report: rate limiting by `REMOTE_ADDR` only
  (proxies, IPv6 /64, no per-client cap, non-atomic counter) and payment
  nonces not bound to the payment. They need a setting and a counter
  table; planned for a later phase.
- An email template that used `<a href="{order_link}">` keeps working.

## Related Requirements
06, 07, 12

## Related Phases
29

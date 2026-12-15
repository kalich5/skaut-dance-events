# Requirement 12 — Security and GDPR

Security:
- capabilities
- nonces
- REST permission callbacks
- prepared SQL
- validation/sanitization/escaping
- CSRF/XSS/SQLi/IDOR protection
- race-condition protection
- secure guest tokens
- appropriate rate limiting
- safe CSV parsing
- safe file handling

Roles:
Administrator, Event Manager, Payment Manager, Check-in Manager, Viewer.

Suggested capabilities:
`sd_manage_events`, `sd_manage_halls`, `sd_manage_ticket_types`,
`sd_manage_orders`, `sd_manage_payments`, `sd_manage_checkin`, `sd_view_reports`,
`sd_export_data`, `sd_manage_settings`.

Administrator has full access. Event Manager runs events, including orders and
payments, but not plugin settings. Payment Manager handles orders, payments and
matching. Check-in Manager handles validation/check-in. Viewer is read-only.

Capability matrix (answered G6, ADR-0013):

| Capability | Administrator | Event Manager | Payment Manager | Check-in Manager | Viewer |
|---|---|---|---|---|---|
| `sd_manage_events` | yes | yes | — | — | — |
| `sd_manage_halls` | yes | yes | — | — | — |
| `sd_manage_ticket_types` | yes | yes | — | — | — |
| `sd_manage_orders` | yes | yes | yes | — | — |
| `sd_manage_payments` | yes | yes | yes | — | — |
| `sd_manage_checkin` | yes | yes | — | yes | — |
| `sd_view_reports` | yes | yes | yes | — | yes |
| `sd_export_data` | yes | yes | yes | — | — |
| `sd_manage_settings` | yes | — | — | — | — |

GDPR:
data minimization, authorized export, anonymization where appropriate, retention,
secure access and practical separation of personal and financial records.
Legally required financial records must not be destroyed merely to remove personal
data.

Retention (MVP): no automatic retention period. An admin can anonymize personal
data manually, per order or for a whole event (buyer name, email, phone, attendee
names, guest tokens). Anonymization keeps financial records (amounts, variable
symbols, payments, order items and states) intact, is irreversible, requires
explicit confirmation and is refused for orders with unresolved payments (Needs
Review). Automatic retention may be added later.

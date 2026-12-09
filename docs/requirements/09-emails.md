# Requirement 09 — Transactional Emails

Support configurable templates for:
- order created/payment instructions
- payment reminder
- payment received
- overdue
- cancelled
- confirmed

Sender name/address is configurable; never hardcode a project-specific address.

Guest links use secure tokens. Email delivery attempts are logged without storing
unnecessary sensitive information.

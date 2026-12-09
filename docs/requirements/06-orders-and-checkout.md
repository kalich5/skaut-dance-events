# Requirement 06 — Orders and Checkout

Guest checkout is required; no WordPress account is necessary.

Customer fields:
- first name
- last name
- email
- phone

Checkout validates event state, reservation ownership and server-side prices, then
creates the order atomically.

Order statuses:
- Pending Payment
- Due
- Overdue
- Paid
- Cancelled
- Completed

Payment due: 3 days after creation. Grace: 24 hours. Unpaid orders may then be
cancelled and seats released. Admin/Event Manager may extend the deadline.

Order items preserve historical pricing and purchase context.

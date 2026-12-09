# Requirement 05 — Ticket Types and Pricing

Ticket types are configured per event and support name, description, price,
capacity, seat/table requirement, sales dates, visibility and active state.

Examples: Standard, VIP, Standing.

Support individual ticket pricing and whole-table special pricing.

Example:
8 × 350 CZK = 2800 CZK
Whole table = 2500 CZK

Prices are validated server-side. Never trust client price values. Historical
order item prices are stored at purchase time.

Whole-table purchase is allowed only when all relevant seats are available and the
operation succeeds atomically.

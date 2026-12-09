# Requirement 08 — Payments

MVP:
- bank transfer
- QR Platba / SPD
- CSV bank import
- automatic matching
- manual matching

Use a payment abstraction such as `PaymentProviderInterface`.

Matching may use variable symbol, amount, currency and available payment metadata.
Ambiguous payments must never be auto-marked as paid.

Payment exceptions (see ADR-0007). A payment is auto-matched to an order only when
the variable symbol identifies exactly one order, the currency matches, the amount
equals the outstanding amount and the order is Pending Payment or Overdue. Every
other case is linked where possible but flagged **Needs Review** and leaves the
order state unchanged:
- late payment — the order is already Cancelled;
- overpayment — amount higher than outstanding;
- underpayment — amount lower than outstanding;
- unknown or ambiguous variable symbol, wrong currency, duplicate payment.

A Payment Manager resolves flagged payments manually (e.g. confirms the order as
paid, or records that money was returned outside the plugin with a note). Refunds
are not executed by the plugin in the MVP.

Default currency: CZK. Use exact monetary representation, never floating point.

QR generation is a separate layer from the core order engine.

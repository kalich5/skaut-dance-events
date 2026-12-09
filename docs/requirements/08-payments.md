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

Default currency: CZK. Use exact monetary representation, never floating point.

QR generation is a separate layer from the core order engine.

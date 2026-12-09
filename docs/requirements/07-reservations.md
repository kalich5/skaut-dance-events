# Requirement 07 — Reservations

Temporary reservation duration: 15 minutes.

Reservations prevent concurrent customers from purchasing the same inventory.

Creation, renewal where supported, conversion to purchase and release must be
concurrency-safe.

Expired reservations release availability. Use reliable scheduled cleanup plus
lazy expiration checks where appropriate.

Guest ownership must use secure random tokens/identifiers.

Whole-table reservations are atomic: all required seats or none.

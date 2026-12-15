# ADR-0012 — Money Representation

## Status
Accepted

## Context
Requirement 08 forbids floating point for money and names CZK as the default
currency. Payment matching (phase 20) must compare amounts and currencies
exactly; bank statements and QR Platba use haléře.

## Decision
- `Domain\Money\Money` is an immutable, non-negative integer amount in minor
  units (haléře) plus a `Currency`. No method accepts or returns a float.
- `Currency` is an ISO 4217 code with its number of minor units; only CZK (2)
  is supported in the MVP, other codes are rejected (G9).
- Arithmetic across currencies throws; overflow throws instead of becoming a
  float; a negative result throws (differences are expressed by `compare`).
- Storage: `BIGINT UNSIGNED` minor units + `CHAR(3)` currency code.
- Display formatting belongs to the UI layer (WordPress i18n).

## Alternatives
Integer haléře without a currency (simpler, but payment matching must check the
currency anyway); whole crowns (bank statements and QR Platba carry haléře);
a money library (runtime dependency for a few lines of code).

## Consequences
Adding a currency is a code change in `Currency` without a schema change. If a
later phase needs signed differences (e.g. overpayment amounts), it adds a
dedicated type instead of allowing negative `Money`.

## Related Requirements
05, 06, 08

## Related Phases
03, 09, 14, 15, 17, 20

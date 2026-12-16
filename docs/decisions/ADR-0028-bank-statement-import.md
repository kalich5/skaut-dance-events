# ADR-0028 — Bank Statement Import

## Status
Accepted

## Context
Requirement 08 asks for a CSV bank import (Fio preset and a generic mapped
import) that never creates duplicate payments. The product owner decided on
2026-12-16: import only (matching is phase 20), preview before storing, and
only incoming payments.

## Decision
- **Storage** (`Migration_0009_Payments`): `sd_payment_batches` (one per
  confirmed file, with row counts and who imported it) and `sd_payments`
  (booking date, amount in minor units, currency, VS, counter-account,
  message, status `unmatched`, nullable order for phase 20).
- **Deduplication**: `Bank_Payment::fingerprint()` is a SHA-256 of the bank
  transaction ID, or of all mapped fields when the file has no ID; UNIQUE on
  the fingerprint plus `INSERT IGNORE`, so re-imports, overlapping statements
  and concurrent imports add nothing twice. Two identical rows without a bank
  ID in one file count as one payment.
- **Parsing** (`Statement_Parser`, no WordPress): UTF-8 (BOM removed) or
  Windows-1250, delimiter `;`, `,` or tab, the header row found by the mapped
  column names (preamble lines skipped), amounts parsed exactly into minor
  units (`1 234,50`, `1.234,50`, `-200.00`), dates `d.m.Y`, `j.n.Y`, `Y-m-d`,
  `d/m/Y`, VS digits without leading zeros. Outgoing and zero rows are
  skipped; invalid rows are reported by row and field and never stored.
  Limits: 2 MB and 5 000 rows (the preview is kept in a transient).
- **Mapping**: `Statement_Mapping::fio()` preset; the generic mapping (column
  header per field, date and amount required) is saved per site in
  `skaut_dance_events_import_mapping`.
- **Admin** (`Payments` screen, `sd_manage_payments`): upload (nonce) →
  preview with counts and invalid rows, kept 30 minutes per user, without the
  raw file → confirm (nonce) → one batch in a transaction. Payments list with
  paging; all values escaped.

## Consequences
- Matching, Needs Review and manual resolution come in phase 20.
- Without the `iconv` extension, Windows-1250 is read as ISO-8859-2 (a few
  letters differ).
- Payments cannot be edited or deleted in the MVP.

## Related Requirements
08, 12

## Related Phases
19, 20

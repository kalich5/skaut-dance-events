# Phase 19 — Payment Import

## Objective
Implement safe CSV bank import.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/08-payments.md`
- `docs/requirements/12-security-and-gdpr.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Import only; matching stays in phase 20. Imported payments are stored as
  `unmatched` and listed.
- Built-in Fio banka preset plus a generic import whose column mapping the
  admin saves once per site.
- Upload shows a preview (new, duplicate, skipped, invalid rows); nothing is
  stored until the admin confirms.
- Only incoming payments are stored; outgoing and zero rows are skipped and
  counted in the summary.
- To be recorded as ADR-0028.

## Detailed Scope
**Storage** (`Migration_0009_Payments`):
- `sd_payment_batches` — id, file name (sanitized), format, rows total /
  imported / duplicate / skipped / invalid, imported_by, created_at.
- `sd_payments` — id, batch_id, bank_tx_id (nullable), fingerprint (sha256),
  booked_on (DATE), amount_minor, currency, variable_symbol, counter_account,
  message (short), status (`unmatched`; matching statuses come in phase 20),
  order_id (nullable, phase 20), created_at; UNIQUE (fingerprint).
- The fingerprint is the bank transaction ID when present, otherwise a hash of
  date, amount, currency, VS, counter-account and message; `INSERT IGNORE`
  makes re-imports and overlapping statements safe, also under concurrency.

**Parsing** (Application/Domain, no WordPress):
- `Csv_Reader`: `fgetcsv` with a detected delimiter (`;` or `,`), BOM removed,
  UTF-8 or Windows-1250 converted to UTF-8, max 2 MB and 5 000 rows (the preview is kept in a transient).
- `Statement_Format`: `Fio` preset (header row `ID pohybu`, `Datum`, `Objem`,
  `Měna`, `Protiúčet`/`Kód banky`, `VS`, `Zpráva pro příjemce`, preamble lines
  skipped) and `Mapped` (saved mapping: column per field, date format).
- Amounts parsed as exact decimals (`1 234,50`, `1234.50`) into minor units,
  never floats; dates `d.m.Y`, `Y-m-d`, `d/m/Y`; VS digits only, max 10.
- Each row → `Bank_Payment` or an error (row number, field) shown in the
  preview; invalid rows are never stored.

**Admin** (`Payments` screen, `sd_manage_payments`):
- upload form (nonce, `.csv`, size limit) → preview from a short-lived
  transient keyed by user (only parsed values, no raw file kept) → confirm →
  batch stored, summary notice;
- mapping form for the generic format (saved option per site);
- list of imported payments (date, amount, VS, counter-account, message,
  status, batch) with paging; no editing yet.
- CSV injection is irrelevant here (no export), but all values are escaped on
  output.

## Tests
- Unit: Fio sample, generic mapping, delimiters, BOM, Windows-1250, amount and
  date parsing, outgoing/zero rows skipped, invalid rows reported, fingerprint
  stable.
- Integration: confirm stores payments once; re-import and overlap give
  duplicates only; capability and nonce required; multisite: payments and
  mapping per site.

## Out of scope here
Matching and Needs Review (phase 20), Fio API, editing or deleting payments,
batch rollback, exports.

## Implementation Rules
- Follow the established architecture.
- Keep business logic testable.
- Respect WordPress Multisite isolation.
- Add tests for important behavior.
- Never trust client-side business values.
- Do not introduce hidden dependencies.
- Document consequential decisions as ADRs.

## Out of Scope
Do not implement later phases except for minimal foundations explicitly required
by this phase.

## Compatibility and Tests

The supported runtime is **WordPress 7.0+ and PHP 8.3+**.

If this phase changes executable behavior, add or update automated tests. Tests
must remain compatible with the minimum supported versions.

When useful, inspect the existing **Skaut Documents** repository/tests for proven
WordPress testing patterns, fixtures, bootstrap and CI techniques. Use it only as
a reference; do not add it as a runtime dependency.

## Validation
Run applicable:
- PHPUnit
- PHPStan
- PHPCS/WPCS
- JS/TS lint/build
- security checks

Review the complete Git diff.

## Definition of Done
- implementation complete
- tests passing
- static analysis passing
- security reviewed
- Multisite reviewed where relevant
- documentation updated
- ADRs updated where relevant
- implementation status updated
- master current phase advanced
- no unrelated changes
- diff reviewed
- committed on a feature branch

## Completion Report
Report:
1. implementation
2. changed files
3. tests/results
4. static analysis
5. security considerations
6. ADRs
7. limitations
8. exact next phase

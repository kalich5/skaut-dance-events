# ADR-0026 — Bank Transfer and QR Platba

## Status
Accepted

## Context
Requirement 08: the MVP is paid by bank transfer with QR Platba (SPD), behind
a payment provider abstraction. The product owner decided on 2026-12-16: one
account per site in the plugin Settings, entered as a Czech account number,
the QR generated in PHP as SVG, shown in the checkout confirmation (emails in
phase 18). Phase 16 is merged here.

## Decision
- **Account**: `Bank_Account` parses `[prefix-]number/bank`, checks both
  mod-11 weights and the bank code, and derives the IBAN (ISO 13616, mod 97 in
  integer chunks). Stored normalized in the site option
  `skaut_dance_events_bank_account`; an invalid entry keeps the saved value
  and shows a settings error. The holder name is optional
  (`skaut_dance_events_account_holder`).
- **SPD**: `Spd_Payment` builds `SPD*1.0*ACC*AM*CC*X-VS*DT*MSG`; the amount
  comes from minor units (`Money::to_decimal`), the due date is the site's
  date, the message (event name and VS) is reduced to printable ASCII without
  `*`, max 60 characters.
- **Provider**: `Payment_Provider` with `Bank_Transfer_Provider` (reads
  `Payee_Settings`). Without an account no instructions are returned and the
  confirmation shows only VS, amount and due date.
- **QR**: `chillerlan/php-qrcode` (MIT/Apache-2.0) renders SVG locally (no
  external service). It is copied with the `SkautDance\Events\Vendor\`
  namespace prefix into the committed `vendor-prefixed/` folder by
  `bin/prefix-vendor.php` (`composer prefix-vendor`) and loaded by
  `autoload.php`, so it cannot clash with other plugins. Strauss was tried but
  fails on Windows paths; the library is plain PSR-4, so a small script is
  enough.
- **REST**: the checkout response gains `payment` (`account`, `iban`, `holder`,
  `message`, `qr_svg`) or `null`. The browser shows the SVG through an `<img>`
  data URL, so nothing in it can run.

## Consequences
- Updating the QR library: `composer update chillerlan/php-qrcode`, then
  `composer prefix-vendor`, and commit `vendor-prefixed/`.
- Emails (phase 18) reuse `Payment_Instructions` and the QR renderer (`Qr_Code`).
- Only CZK and Czech accounts are supported.

## Related Requirements
08, 06, 12

## Related Phases
16, 17, 18, 20

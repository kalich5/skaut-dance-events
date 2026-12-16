# Phase 17 — Payment And Qr

## Objective
Implement bank-transfer payment data, QR Platba/SPD and provider abstraction.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/08-payments.md`
- `docs/requirements/06-orders-and-checkout.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- One bank account per site, in the plugin Settings (each site of a network has
  its own).
- The admin enters a Czech account number (`[prefix-]number/bank`); the plugin
  validates it (mod-11 checks, 4-digit bank code) and derives the IBAN; both are
  shown.
- The QR image is an SVG generated in PHP with `chillerlan/php-qrcode` (MIT),
  so emails (phase 18) can reuse it.
- Payment details with the QR are shown in the checkout confirmation of the
  hall map block; emails follow in phase 18.
- Phase 16 is merged here (variable symbols were done in phase 14).
- Recorded as ADR-0026.

## Detailed Scope
**Domain** (`Domain\Payment`):
- `Bank_Account` — parse/validate a Czech account, `iban()` (CZ + check digits
  computed with mod 97 on integers/strings, no floats), `__toString()` national
  format.
- `Spd_Payment` — builds the QR Platba string (`SPD*1.0*ACC:<IBAN>*AM:<amount
  with 2 decimals from minor units>*CC:CZK*X-VS:<VS>*DT:<YYYYMMDD>*MSG:<event
  name, ASCII, max 60>`), escaping `*` and limiting lengths per the SPD 1.0
  specification.

**Application:**
- `Payment_Provider` interface (`instructions(Placed_Order, event): ?Payment_Instructions`)
  with one implementation `Bank_Transfer_Provider`; returns null when no account
  is configured.
- `Payment_Instructions`: account (national + IBAN), amount, VS, due date,
  message, SPD string.

**Infrastructure:**
- Setting `skaut_dance_events_bank_account` in `Settings_Screen` (sanitized and
  validated on save; error notice on an invalid number), and the account
  holder name for the confirmation.
- `Qr_Svg` renders an SPD string as an inline SVG (no external requests).
- Dependency packaging: `chillerlan/php-qrcode` with its dependency is copied
  with a namespace prefix (`SkautDance\Events\Vendor\…`, Strauss as a dev
  tool) into a committed `vendor-prefixed/` folder loaded by `autoload.php`,
  so the plugin package stays self-contained and cannot clash with other
  plugins.
- Checkout response gains `payment`: `{account, iban, amount, variable_symbol,
  due_at, message, qr_svg}` (or `null` when no account is configured).

**Frontend:** the confirmation in the hall map block shows the payment details
and the QR (`alt` text, the SVG built from server data only, sanitized with
`wp_kses` allow-list); no account → only VS, amount and due date as now.

## Tests
- Unit: account validation (valid, wrong checksum, prefix, bank code), IBAN
  (known pairs), SPD string (amount format, escaping, message trimming,
  diacritics removed), provider without an account.
- Integration: settings save/validation and per-site isolation (multisite),
  checkout response with and without an account, SVG output escaped.
- JS: confirmation rendering of payment details.

## Out of scope here
Emails, payment import and matching, refunds, other providers or currencies.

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

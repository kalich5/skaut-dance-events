# Skaut Dance Events — Claude Code Instructions

## Project
Skaut Dance Events is a WordPress Multisite-compatible event, seating, ticketing
and payment management plugin.

## Identity
- Plugin: Skaut Dance Events
- Slug: `skaut-dance-events`
- Namespace: `SkautDance\Events`
- Text domain: `skaut-dance-events`
- DB suffix: `sd_`
- Repository: `kalich5/skaut-dance-events`

Database tables must use `{$wpdb->prefix}sd_<table>`. Never hardcode `wp_`.

## Language
Technical implementation is English-first. User-facing strings must use WordPress
i18n with text domain `skaut-dance-events`.

## Non-negotiable rules
1. WordPress Multisite compatible.
2. Data isolated per site.
3. No WooCommerce dependency.
4. Core transactional data uses custom DB tables.
5. Server is authoritative for price, availability and state.
6. Prevent double booking and race conditions.
7. Prepared SQL, validation, sanitization and escaping.
8. Modular, testable architecture; avoid god classes.
9. Do not silently change business requirements.
10. Make reasonable non-blocking decisions and document meaningful ones as ADRs.
11. Do not implement the entire system in one operation.

## Documentation workflow
Before work:
1. Read this file.
2. Read `docs/MASTER.md`.
3. Read `docs/IMPLEMENTATION-STATUS.md`.
4. Read the current phase in `docs/phases/`.
5. Read only the relevant files in `docs/requirements/`.
6. Read relevant ADRs.
7. Inspect existing source and tests.

After work:
1. Run applicable tests.
2. Run PHPStan.
3. Run PHPCS/WPCS.
4. Run JS/TS checks when applicable.
5. Review Git diff.
6. Review security and Multisite behavior.
7. Update docs and ADRs.
8. Update implementation status.
9. Update current/next phase.
10. Commit on a feature branch.
11. Report implementation, tests, validation, decisions, limitations and next phase.

## Git
Keep `main` stable. Use feature branches for significant work.
Do not modify unrelated files or commit secrets.

## Security
Always consider capabilities, nonces, REST permissions, CSRF, XSS, SQL injection,
IDOR, race conditions, enumeration, rate limiting, secure guest tokens, data
exposure and safe CSV/file handling.

## Money
Never use floating point for money. Use exact integer minor units or another
documented exact representation. Default currency: CZK.

## Reservations
Temporary reservation: 15 minutes. Whole-table reservation/purchase is atomic.

## Payments
MVP: bank transfer, QR Platba/SPD, CSV import, automatic/manual matching.
Ambiguous payments must never be auto-marked as paid.

## Supported Runtime and Test Matrix

The plugin is explicitly written and tested for:

- WordPress 7.0 and newer
- PHP 8.3 and newer

These are minimum supported versions. Every implemented feature must include
appropriate automated tests for the supported environment. CI must test at least
the minimum supported versions and, where practical, newer supported versions.

## Testing

Important behavior must be automated, including Multisite isolation, pricing,
reservations/concurrency, whole-table atomicity, order transitions, variable
symbols, payment matching, permissions and REST authorization.

When designing tests, Claude Code should inspect and take inspiration from the
existing **Skaut Documents** repository/tests if that repository is available in
the user's GitHub environment. Reuse proven testing patterns, fixtures, bootstrap
approaches and WordPress test setup where they fit this project. Do not copy
unrelated implementation or introduce a runtime dependency on that repository.

## Never
- build all phases at once;
- hardcode `wp_`;
- trust browser prices;
- bypass capability checks;
- add WooCommerce as a hidden dependency;
- store core transactional data in posts/postmeta;
- expose unnecessary customer data;
- make unrelated refactors.

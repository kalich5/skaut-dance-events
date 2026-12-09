# Requirement 14 — Testing and Compatibility

## Supported Versions

The plugin is explicitly written and tested for:
- WordPress 7.0 and newer
- PHP 8.3 and newer

These are minimum supported versions.

## Test Requirement

Every phase that introduces or changes executable behavior must include appropriate
automated tests. Tests must validate real business behavior, not only coverage.

Important areas include Multisite isolation, migrations, domain rules, event
lifecycle, hall snapshots, pricing, reservations, concurrency, whole-table atomicity,
checkout, order transitions, variable symbols, payment matching, REST permissions,
capabilities, guest access and security-sensitive behavior.

## CI Matrix

CI must test at least the minimum supported combination: PHP 8.3 with WordPress 7.x.
Where practical, also test current supported PHP and WordPress releases.

## Reference Repository

Claude Code may inspect the existing **Skaut Documents** repository/tests
(`kalich5/skaut-drive-documents`, fork of `skaut/skaut-google-drive-documents`) in the
user's GitHub environment as a reference for WordPress test bootstrap, PHPUnit
configuration, factories, fixtures, integration-test structure, Multisite setup,
CI matrix and reusable testing utilities.

The reference repository is not a dependency of Skaut Dance Events. Do not copy
unrelated business logic. Adapt only testing patterns that fit this project.

## Compatibility Discipline

Do not use APIs introduced after PHP 8.3 or WordPress 7.0 without documenting a
new compatibility requirement. If a newer API is genuinely required, document the
compatibility impact before changing the supported minimum.

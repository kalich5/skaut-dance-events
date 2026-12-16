# Development

How to work on Skaut Dance Events. Architecture: [ARCHITECTURE.md](ARCHITECTURE.md);
tests and CI: [TESTING.md](TESTING.md); REST API: [API.md](API.md); decisions:
[decisions/](decisions/). User documentation (Czech): [guide/cs/](guide/cs/).

## Requirements
- PHP 8.3+ with `mbstring`, `openssl`, `curl`, `zip` (and `gd` for QR PNG tests)
- Composer, Node (version in `.nvmrc`) and npm
- For integration tests: MySQL 8 and Subversion (or rely on CI, ADR-0010)

## Setup
```sh
composer install
npm ci
npm run build        # or: npm run start (watch)
```
Link or copy the repository into `wp-content/plugins/skaut-dance-events` of a
local WordPress 7.0+ and activate it.

The QR library is bundled under `vendor-prefixed/` with a prefixed namespace
(`composer prefix-vendor`, `bin/prefix-vendor.php`); the plugin has no runtime
Composer autoloader (`autoload.php`).

## Checks
| What | Command |
|---|---|
| PHPCS (WPCS 3, Slevomat) | `vendor/bin/phpcs` (fix: `vendor/bin/phpcbf`) |
| PHPStan level 8 | `vendor/bin/phpstan analyse --memory-limit=1G` |
| Unit tests | `vendor/bin/phpunit -c phpunit-unit.xml.dist` |
| Integration tests | see [TESTING.md](TESTING.md) |
| JS lint / types / tests | `npm run lint:js`, `npm run typecheck`, `npm run test:js` |
| Load tests | CI job `load` (`tests/Load/run.php`) |
| ZIP smoke test | CI job `smoke` (`tests/Smoke/smoke.sh <zip> <wp-version> [multisite]`) |
| End-to-end tests | CI job `e2e` (`tests/E2E/setup.sh <zip> <wp-version>`, then `npm run test:e2e`; locally set `E2E_BASE_URL`, `E2E_USER`, `E2E_PASSWORD`, `E2E_EVENT`) |

CI (`.github/workflows/ci.yml`) is authoritative; a change is done when every
job is green.

## Layout
- `src/Domain` – entities and rules, no WordPress.
- `src/Application` – services and repository interfaces.
- `src/Infrastructure` – `$wpdb` repositories, migrations, REST, WordPress glue.
- `src/Admin`, `src/Frontend` – screens, actions, blocks.
- `blocks/` – `block.json` files; `assets/src/` – TypeScript (hall editor,
  hall map, order block); `templates/` – public templates.

Rules that always apply: tables `{$wpdb->prefix}sd_*` (never `wp_`), money as
integer minor units, server-side prices and availability, prepared SQL,
capability + nonce on every admin action, blocks only (no shortcodes).
New schema = a new `Migration_00NN_*` registered in `Migrations::shipped()`.

## Extension points
| Kind | Name | Purpose |
|---|---|---|
| Filter | `skaut_dance_events_hall_map_labels` | seat state labels of the hall map: array with `available`, `selected`, `reserved`, `unavailable` |
| Theme templates | `skaut-dance-events/hall-map.php`, `order.php`, `unavailable.php` | copy from `templates/` to the (child) theme folder `skaut-dance-events/` to override |
| CSS | `--sde-*` custom properties | defaults come from `--wp--preset--*` (theme.json); override them on `.sde-hall-map` (ADR-0015) |
| Cron hooks | `skaut_dance_events_reservation_cleanup`, `skaut_dance_events_order_expiry`, `skaut_dance_events_email_queue` | every 5 minutes (`skaut_dance_events_five_minutes`) |
| WP-CLI | `wp skaut-dance-events demo create\|delete` | demo data of the current site (ADR-0043) |
| REST | `skaut-dance-events/v1` | see [API.md](API.md) |
| Capabilities | `sd_manage_events`, `sd_manage_halls`, `sd_manage_ticket_types`, `sd_manage_orders`, `sd_manage_payments`, `sd_manage_checkin`, `sd_view_reports`, `sd_export_data`, `sd_manage_settings` | roles: `sd_event_manager`, `sd_payment_manager`, `sd_checkin_manager`, `sd_viewer` (ADR-0013) |

## Workflow
The project is built phase by phase (`docs/MASTER.md`,
`docs/IMPLEMENTATION-STATUS.md`, `docs/phases/`). Work on a feature branch,
keep `main` stable, record consequential decisions as ADRs and update the
status files. Commit messages: `feat:`, `fix:`, `test:`, `ci:`, `docs:`.

## Packaging and release
```sh
bin/package.sh            # npm ci + build, then dist/skaut-dance-events.zip
bin/package.sh --skip-build
```
Release: set the same version in the `Version` header of
`skaut-dance-events.php` and `Stable tag` in `readme.txt`, add a changelog
entry, merge to `main`, then push a tag `vX.Y.Z`. The Release workflow checks
the versions and attaches the ZIP to a GitHub Release (ADR-0042).

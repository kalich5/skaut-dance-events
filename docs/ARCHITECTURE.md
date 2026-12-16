# Architecture

## Entry point
`skaut-dance-events.php` loads `autoload.php`, a small PSR-4 autoloader (the
plugin has no runtime Composer dependencies; `uninstall.php` uses it too),
builds the object graph and calls
`Plugin::register()`. `Plugin` only wires callbacks to WordPress hooks; it holds
no business logic.

WordPress hook registration goes through the `Hooks` interface
(`Infrastructure\WordPress\WordPress_Hooks` in production, a fake in unit tests),
so wiring is testable without WordPress.

## Namespaces and layers
Root namespace `SkautDance\Events\` → `src/`. File names follow PSR-4
(`src/Lifecycle/Activator.php`), class names use WordPress style
(`Site_Provisioner`).

| Namespace | Responsibility | May depend on |
|---|---|---|
| `Domain` | Entities, value objects, domain rules (money, states, symbols). | nothing |
| `Application` | Use cases, transactions, repository and service interfaces, capabilities and roles. | `Domain` |
| `Infrastructure` | Persistence (`$wpdb`, `{$wpdb->prefix}sd_*` tables), WordPress integration, email, QR, CSV. | `Application`, `Domain` |
| `Admin` | Admin screens, menu, notices. | `Application`, `Domain`; option names from `Infrastructure`/`Lifecycle` |
| `Rest` | REST controllers and permission callbacks. | `Application`, `Domain` |
| `Public` | Public pages, hall map, checkout UI. | `Application`, `Domain` |
| `Lifecycle` | Activation, deactivation, site provisioning (ADR-0008). | `Application`, `Infrastructure` |

Directories are created when the first class needs them. WordPress functions
are used only outside `Domain` and `Application`.

## Multisite
Every site has its own tables and data (ADR-0001). `Lifecycle\Activator`
provisions the current site, every site on network activation, and each new site
on `wp_initialize_site` when the plugin is network-active (ADR-0008) through
`Lifecycle\Schema_Site_Provisioner`, which runs the `Migrator`.

## Database (ADR-0002, ADR-0011)
- **Tables** are named only through `Infrastructure\Database\Table_Names`:
  `{$wpdb->prefix}sd_<name>`, short names `[a-z0-9_]+`. Never `wp_`.
- **Migrations** implement `Infrastructure\Database\Migration` (`version()`,
  `tables()`, `up()`), are listed in order in `Migrations::shipped()` and follow
  the conventions in the interface docblock (`CREATE TABLE IF NOT EXISTS`,
  InnoDB, `get_charset_collate()`, explicit keys and indexes). A phase that needs
  a table appends a migration; shipped migrations are never edited.
- **`Migrator`** brings the current site to the newest version. It stores the
  version (`skaut_dance_events_db_version`) after each migration, so a failure
  is resumable; it records failures in `skaut_dance_events_db_error` and the
  server log; a per-site lock (`skaut_dance_events_db_lock`, atomic
  `INSERT IGNORE`, 5-minute expiry) prevents parallel runs.
- **When it runs**: on activation (every site on network activation), for a new
  network site (`wp_initialize_site`), and lazily on `plugins_loaded` when the
  stored version is behind (one autoloaded option read per request).
- **Data removal**: deleting a network site drops its plugin tables via
  `wpmu_drop_tables`. Uninstall removes the lock/error options on every site and
  drops tables and the version only where the site option
  `skaut_dance_events_delete_data_on_uninstall` is true (default false; admin
  toggle in phase 04). Tables to drop come from `Migration::tables()`.

## Domain and application (ADR-0003, ADR-0012)
- **`Domain`** holds value objects and rules: `Money\Money` and
  `Money\Currency` (integer minor units, CZK only), `Payment\Variable_Symbol`,
  `Order\Order_Status` (transitions of requirement 06), `Shared\Entity_Id`
  (one subclass per entity, added with the entity) and `Shared\Domain_Exception`
  (base of all rule violations). It uses no WordPress functions and no globals;
  unit tests load it without WordPress.
- **`Application`** holds use cases and the interfaces they need, e.g. `Clock`
  (site timezone; `Infrastructure\WordPress\WordPress_Clock` in production).
  Domain code receives times as arguments.
- **Repositories**: interfaces in `Application`, implementations in
  `Infrastructure\Persistence` built on `Table_Names` and prepared SQL. They act
  on the current site only (ADR-0001).
- **Use cases** validate input and load prices, availability and states from
  repositories; client-supplied business values are never trusted (ADR-0003).
- **Money in the database**: `BIGINT UNSIGNED` minor units + `CHAR(3)` currency
  code.
- Entities (Event, Hall, Order, …) are added by the phases that first use them,
  together with their tables (ADR-0011).

## Admin, roles and capabilities (ADR-0013)
- **Capabilities** are `Application\Capability` (`sd_*`); the role matrix is
  `Application\Roles` (requirement 12). Code checks capabilities, never roles.
- **Roles** are stored per site. `Lifecycle\Role_Installer` installs them during
  site provisioning (activation, new site) and lazily on `plugins_loaded` when
  `skaut_dance_events_roles_version` is behind `Roles::VERSION` — bump it with
  every matrix change. Uninstall removes the roles and all `sd_*` capabilities.
- **Screens** implement `Admin\Screen`; `Admin\Menu` adds the ones the current
  user may open under one "Dance Events" menu, whose top-level entry is the
  first accessible screen. Each screen checks its capability again in
  `render()` and escapes all output. New screens are passed to `Menu` in the
  plugin file.
- **Settings** use the Settings API (nonce, `options.php`) with
  `option_page_capability_*` set to `sd_manage_settings`.

## Persistence and events (ADR-0014)
- **Repositories** (`Infrastructure\Persistence\Wpdb_*`) take `$wpdb` and name
  tables through `Table_Names` on every call, so they follow `switch_to_blog()`.
  Table names go through the `%i` placeholder; every value is prepared.
- **Times** are `DATETIME` in UTC; conversion to the site timezone happens only
  in the admin (input `datetime-local`, display `wp_date`).
- **Optimistic locking**: rows that admins edit carry `version`; updates use
  `WHERE id = … AND version = …` and raise `Application\Concurrent_Modification`
  when no row matched. Missing records raise `Application\Not_Found`.
- **Admin forms** post to `admin-post.php` (`admin_post_*`), check the
  capability and a nonce bound to the action and record ID, then redirect
  (POST/redirect/GET) with a message or error code in the URL. Rejected input
  is kept for five minutes in a per-user transient to refill the form.
- **Events**: `Domain\Event` (`Event`, `Event_Data`, `Event_Status`),
  `Application\Event` (`Event_Repository`, `Event_Service`), table `sd_events`
  (migration 1), admin `Admin\Events_Screen` (top-level menu entry),
  `Admin\Event_List_Table`, `Admin\Event_Actions`.

## Hall templates (ADR-0016)
- `Domain\Hall\Hall_Layout` validates the layout JSON document and returns its
  canonical form; `Table_Seats` places table seats automatically and counts
  sellable seats. `Hall_Template` holds name, description, layout and version.
- `Application\Hall\Hall_Template_Service`: create, update (name, description,
  canvas size), `replace_layout` (phase 07 editor), duplicate, delete, import,
  export. Table `sd_hall_templates` (migration 2) stores the layout as
  `LONGTEXT` plus `seat_count` for listings; loaded layouts are validated again.
- Admin: `Admin\Halls_Screen` (`sd_manage_halls`, submenu after Events),
  `Admin\Hall_Template_List_Table`, `Admin\Hall_Template_Actions` (save,
  duplicate, delete, import upload, export download with `nosniff`) and
  `Admin\Hall_Layout_Preview`, a static SVG with `role="img"`, title and
  description, every value escaped.

## Hall editor (ADR-0017)
- REST: `Infrastructure\Rest\Hall_Layout_Controller` registers
  `skaut-dance-events/v1/hall-templates/{id}/layout` (GET, PUT) on
  `rest_api_init`; permission `sd_manage_halls`; `PUT` goes through
  `Hall_Template_Service::replace_layout` with the loaded version.
- Admin: `Admin\Hall_Editor_Assets` enqueues `build/hall-editor.js` and `.css`
  on the Edit Hall screen only. `Halls_Screen` wraps the static preview in
  `#sde-hall-editor` with `data-template`, `data-version` and `data-layout`.
- JS (`assets/src/hall-editor/`, TypeScript): `layout.ts` (types, limits,
  client validation, seat placement mirroring `Table_Seats`), `operations.ts`
  (pure edits), `history.ts` (undo/redo), `api.ts` (`apiFetch`), `keyboard.ts`,
  `Canvas.tsx` (SVG, drag, rotate, resize, pan), `Properties.tsx`,
  `Editor.tsx`, `index.tsx` (mount). Toolchain: `package.json` scripts
  `build`, `start`, `lint:js`, `format`, `typecheck`, `test:js`.

## Event halls (ADR-0018)
- `Domain\Hall\Event_Hall` is the snapshot of a template for one event;
  `seats()` expands sellable seats (`Event_Seat`, keys `t1:3` / `s1`) with
  `Table_Seats`. `Event_Status::allows_hall_change()` (Draft, Preparing) guards
  every change; otherwise `Event_Hall_Locked`.
- `Application\Hall\Event_Hall_Service`: `assign` (also loads again) and
  `remove`, with the loaded event version.
- Migration 3: `sd_event_halls` (layout copy, source template, counts) and
  `sd_event_seats` (one row per sellable seat). `Wpdb_Event_Hall_Repository`
  replaces both and bumps the event version in one transaction
  (`Infrastructure\Database\Transaction` / `Wpdb_Transaction`).
- Admin: the event edit screen has a "Hall" section (summary, preview, assign /
  load again / remove forms handled by `Admin\Event_Hall_Actions`); the event
  list has a hall column.

## Ticket types (ADR-0019)
- `Domain\Ticket\Ticket_Type` (+ `Ticket_Type_Data`, `Ticket_Kind`,
  `Ticket_Visibility`) belongs to one event; seated types are assigned to
  tables and standalone seats, standing types have a capacity.
  `with_data()` / `assert_deletable()` enforce what is locked after sales
  open (`Ticket_Type_Locked`); `is_on_sale()` combines the event and type
  windows.
- `Domain\Ticket\Price_Calculator` prices `Ticket_Selection`s (seats, whole
  tables, standing quantities) from stored types only; `Money::from_decimal()`
  parses admin input exactly.
- `Application\Ticket\Ticket_Type_Service`: create, update, delete and
  `assign` (object ID → type) with versions.
- Migration 4: `sd_ticket_types` and `sd_event_seats.ticket_type_id`.
  `Wpdb_Ticket_Type_Repository` guards updates and deletions by type version
  and event status; `Wpdb_Event_Hall_Repository::assign_types()` writes the
  assignment with the event version claim and keeps it on hall reload.
- Admin: the event edit screen renders `Admin\Ticket_Types_Section` (types
  list, add/edit form, seat assignment form) handled by
  `Admin\Ticket_Type_Actions`.

## Public hall map (ADR-0020)
- `Application\Frontend\Public_Hall_Map` → `Hall_Map` (event, layout,
  `Sales_State`, seat key → public type + availability, public types,
  available counts). Returns null for non-public events; nothing else leaves.
- `Frontend\Hall_Map_Block` registers the dynamic block from
  `blocks/hall-map/block.json` (no shortcode, ADR-0015), the built scripts
  `build/hall-map-editor.js` and `build/hall-map-view.js`, and the editor's
  event list. `Frontend\Hall_Map_Svg` draws the hall; `Frontend\Templates`
  renders `templates/*.php`, overridable from the theme.
- `Infrastructure\WordPress\Money_Formatter` formats money for people (admin
  and public).

## REST API (ADR-0021)

- `Infrastructure\Rest\Rest_Api` holds the namespace `skaut-dance-events/v1`,
  the positive-ID route segment and the shared `WP_Error` builders.
- `Hall_Layout_Controller` (admin, `sd_manage_halls`) and
  `Public_Hall_Controller` (public reads) register on `rest_api_init`.
- The public routes read `Application\Frontend\Public_Hall_Map`, the same
  read model as the block; `Hall_Map_Json` shapes the responses
  (`docs/API.md`).

## Reservations (ADR-0022)

- `Domain\Reservation`: `Reservation`, `Reservation_Item`, `Reservation_Token`
  (random token, SHA-256 hash), `Invalid_Reservation`.
- `Application\Reservation\Reservation_Service` checks every request against
  `Public_Hall_Map` and delegates atomic writes to `Reservation_Repository`
  (`Wpdb_Reservation_Repository`: holds keyed by event and seat, limits checked
  under row locks). `Seat_Holds` is the read side the public map uses.
- `Infrastructure\Rest\Reservation_Controller` (token header) with
  `Rate_Limiter`; `Infrastructure\WordPress\Reservation_Cleanup` (WP-Cron).

## Public selection (ADR-0023)

- `Hall_Map_Svg` turns seats and whole tables into buttons while sales are
  open; `templates/hall-map.php` adds the cart panel.
- `assets/src/hall-map/reservation.ts` (REST calls, stored token, formatting;
  unit tested) and `cart.ts` (DOM) run in the block's view script next to the
  pan and zoom of `view.ts`.

## Checkout and orders (ADR-0024)

- `Domain\Order\Customer` (validation), `Price_Calculator::per_ticket`.
- `Application\Order\Checkout_Service` checks the reservation and sales,
  prices every ticket and calls `Order_Repository::place`
  (`Wpdb_Order_Repository`: one transaction with the variable symbol
  sequence, order, tickets, sold seats and deleting the reservation).
- `Seat_Holds` also reports sold seats and standing tickets to the map and to
  reservation limits.
- The checkout route lives in `Reservation_Controller`; the form in the hall
  map block (`cart.ts`).

## Order lifecycle (ADR-0025)

- `Application\Order\Order_Service`: admin transitions and `expire()`;
  `Order_Repository::change` stores a status change, its history row and
  releases seats of a cancelled order in one transaction with a version check.
- `Infrastructure\WordPress\Order_Expiry`: the five-minute WP-Cron job.

## Payments (ADR-0026)

- `Domain\Payment\Bank_Account` (Czech account, IBAN) and `Spd_Payment`
  (QR Platba string).
- `Application\Payment\Payment_Provider` with `Bank_Transfer_Provider`,
  reading `Payee_Settings` (`WordPress_Payee_Settings`: site options).
- `Infrastructure\WordPress\Qr_Code` renders the QR (SVG, and PNG for emails) with the bundled,
  namespace-prefixed library in `vendor-prefixed/` (`bin/prefix-vendor.php`).

## Emails (ADR-0027)

- `Application\Email\Email_Type`, `Queued_Email` (retry and reminder rules).
- `Infrastructure\Persistence\Wpdb_Email_Queue`: the outbox, written by
  `Wpdb_Order_Repository` in the order transaction.
- `Infrastructure\WordPress\Email_Sender` (shutdown + five-minute cron) and
  `Email_Templates`; `Admin\Email_Settings_Section` on the Settings screen.

## Bank statement import (ADR-0028)

- `Domain\Payment\Bank_Payment` (fingerprint), `Application\Payment\Statement_Parser`,
  `Statement_Mapping`, `Parsed_Statement`.
- `Infrastructure\Persistence\Wpdb_Payment_Repository` (batches, payments).
- `Admin\Payments_Screen` and `Payment_Actions` (upload → preview → confirm, mapping).

## Payment matching (ADR-0029)

- `Application\Payment\Payment_Matcher` (automatic rules, pay/link/resolve) over the
  `Payment_Ledger` interface, implemented by `Wpdb_Payment_Repository`.
- `Order_Repository::change()` runs the payment updates in the order's transaction.

## Order administration (ADR-0030)

- `Admin\Orders_Screen` reads through `Infrastructure\Persistence\Wpdb_Order_Query`.
- `Admin\Order_Actions` changes orders through `Order_Service` (incl. `update_details`)
  and resends emails through `Wpdb_Email_Queue::resend()`.

## Guest order page (ADR-0031)

- `Application\Order\Order_Token` signs and verifies links; `Infrastructure\WordPress\Order_Link`
  holds the site key, the page option and builds URLs (also `{order_link}` in emails).
- `Frontend\Order_Block` (block `skaut-dance-events/order`, template `templates/order.php`)
  reads through `Wpdb_Order_Query`, rate-limits wrong tokens with `Rate_Limiter`.
- Payments: `Payment_Matcher::reopen()`, `Wpdb_Payment_Repository::batches()` and the
  search/date filter of `page()`/`count()`.

## Event overview (ADR-0032)

- `Admin\Overview_Screen` (first menu entry) combines `Application\Report\Event_Overview`
  (capacity, active holds, sales state) with the aggregate queries
  `Wpdb_Order_Query::status_totals()` and `type_totals()`.
- Reports (ADR-0033): `Wpdb_Order_Query::daily_totals()` and `payment_totals()` feed the
  sales by day and the payment reconciliation on the Overview.

## Exports (ADR-0034)

- `Admin\Export_Actions` streams CSV through `Infrastructure\Csv\Csv_Writer` from the read
  models (`Wpdb_Order_Query::export_*`, `customers`, `Wpdb_Payment_Repository::page`) and
  records each export in `Infrastructure\WordPress\Export_Log`.

## Check-in (ADR-0035)

- `Application\Checkin\Checkin_Service` over `Checkin_Store`, implemented by
  `Infrastructure\Persistence\Wpdb_Checkin_Store` (tables `checkins`, `checkin_log`), which also
  serves the search, counts and the export.
- `Admin\Checkin_Screen` and `Admin\Checkin_Actions` (`sd_manage_checkin`).

## Accessibility (ADR-0036)

- Hall map keyboard model (roving tabindex) in `assets/src/hall-map/cart.ts` with `rovingIndex()`.
- axe-core checks in `assets/src/hall-map/a11y.test.ts` (jsdom).

## Responsive UX (ADR-0037)

- Cart bar in `assets/src/hall-map/cart.ts` (`showBar`, `ticketCount`); card layout in the block `style.css` files driven by `data-label`.

## Security audit (ADR-0038)

- Report in `docs/security/AUDIT-2026-12.md`; capability matrix test in `tests/Integration/Capability_Matrix_Test.php`.

## Privacy (ADR-0039)

- `Infrastructure\Persistence\Wpdb_Order_Anonymizer`; `Admin\Privacy_Actions` (forms on the order detail and Overview); `Admin\Privacy_Tools` (WordPress exporter, eraser, policy text).

## Performance (ADR-0040)

- `tests/Integration/Performance_Test.php` keeps query counts independent of event size; report in `docs/performance/AUDIT-2026-12.md`.

## Load tests (ADR-0041)

- `tests/Load/` runs parallel workers against MySQL in the CI job `load`; report in `docs/performance/LOAD-2026-12.md`.

## Packaging and release (ADR-0042)

- `bin/package.sh` builds `dist/skaut-dance-events.zip`; CI jobs `package`, `plugin-check` (on the ZIP) and `smoke` (`tests/Smoke/`, single site and multisite install); `release.yml` attaches the ZIP to a GitHub Release on `v*` tags.

## Documentation (phase 35)

- Users (Czech): `docs/guide/cs/poradatel.md`, `docs/guide/cs/provoz.md`; developers: `docs/DEVELOPMENT.md` (extension points), `docs/TESTING.md`, `docs/API.md`.

## Demo data (ADR-0043)

- `wp skaut-dance-events demo create|delete` (`src/Cli/Demo_Command.php`, `src/Infrastructure/Demo/Demo_Data.php`): a marked scenario built through the production services; emails skipped; removal of exactly the demo records.

## End-to-end tests (ADR-0044)

- Playwright (`tests/E2E/`, `playwright.config.ts`) runs in the CI job `e2e` against the release ZIP with demo data.

## Order QR code and PDF (ADR-0046, ADR-0047)

- `Ticket_Code` signs one code per order; `Order_Pdf` (tFPDF, `vendor-prefixed/setasign/tfpdf`) writes the ticket PDF, `Order_Pdfs` fills it; the Order block and the paid email deliver it; `Checkin_Controller` (`/checkin/scan`, `/checkin/tickets`) and `assets/src/checkin/scan.ts` show the order and check in the confirmed tickets.

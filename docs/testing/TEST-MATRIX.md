# Test matrix — requirement 14 (phase 33)

Each important area and the tests that cover it. CI: unit; integration on
PHP 8.3/8.4/8.5 × WordPress 7.0/latest and multisite; load job (20 parallel
workers, MySQL 8).

| Area | Tests |
|---|---|
| Multisite isolation | `Multisite_Events_Test`, `Multisite_Halls_Test` (templates, event halls, ticket types, block, public REST, reservations), `Multisite_Orders_Test` (orders, privacy export/erase, anonymization, check-in), `Payment_Import_Test::test_sites_are_isolated`, `Multisite_Roles_Test`, `Multisite_Schema_Test`, `Multisite_Provisioning_Test`, `Hall_Layout_Rest_Test::test_other_site_template_is_not_changed` |
| Migrations | `Migrations_Test`, `Migrator_Test`, `Multisite_Schema_Test`, `Plugin_Loading_Test` |
| Domain rules | `Unit/Domain/*`, `Event_Test`, `Event_Status_Test`, `Hall_Layout_Test`, `Ticket_Type_Test`, `Order_Status_Test` |
| Event lifecycle | `Event_Service_Test`, `Event_Admin_Test::test_change_status`, `Ticket_Type_Test::test_status_race` |
| Hall snapshots | `Event_Hall_Test::test_snapshot_is_independent`, `test_locked_after_sales_open`, `Event_Hall_Service_Test` |
| Pricing (integer minor units) | `Money_Test`, `Ticket_Type_Test` (Price_Calculator), `Reservation_Test::test_seats_and_tables` (whole-table price), `Load: full_sale` (equal totals) |
| Reservations | `Reservation_Test::test_seats_and_tables`, `test_limits`, `test_expiry`, `test_sales_must_be_open`, `test_rest` |
| Concurrency | `Load_Scenarios` (same seat, table vs. seats, checkout vs. cleanup, full sale, parallel payments), `Reservation_Test::test_checkout_rechecks_items`, `Event_Hall_Test::test_stale_view_writes_nothing`, optimistic locking tests |
| Whole-table atomicity | `Reservation_Test::test_seats_and_tables`, `Event_Hall_Test::test_failed_seat_insert_rolls_back`, `Load: same_table` |
| Checkout | `Reservation_Test::test_checkout`, `test_checkout_rest`, `test_checkout_rechecks_items`, `Load: checkout_vs_cleanup` |
| Order transitions | `Order_Service_Test`, `Order_Status_Test`, `Reservation_Test::test_order_lifecycle`, `test_order_admin` |
| Variable symbols | `Variable_Symbol_Test`, `Load: full_sale` (unique) |
| Payment matching | `Payment_Matcher_Test`, `Statement_Parser_Test`, `Payment_Import_Test`, `Reservation_Test::test_payment_matching`, `Load: payments` |
| QR Platba | `Payment_Test::test_spd`, `Qr_Code_Test` (PNG decodes back to the SPD string) |
| REST permissions | `Rest_Matrix_Test` (every route × no user / role / cookie without nonce / no or unknown token), `Hall_Layout_Rest_Test`, `Public_Hall_Rest_Test` |
| Capabilities | `Capability_Matrix_Test` (every admin action × role), `Roles_Test`, `Role_Installer_Test`, `Admin_Screens_Test::test_menu_per_role` |
| Guest access | `Order_Token_Test`, `Reservation_Test::test_order_page`, `Rest_Matrix_Test::test_guest_routes` |
| Security-sensitive | nonces in `*_Admin_Test`, `Reservation_Test::test_exports` (CSV formula guard), email escaping, `Hall_Map_Block_Test::test_not_public_reveals_nothing` |
| GDPR | `Reservation_Test::test_anonymization`, `Multisite_Orders_Test` |
| Performance | `Performance_Test` (queries independent of event size, map JSON size) |
| Accessibility / responsive | `assets/src/hall-map/a11y.test.ts` (axe, keyboard, cart bar) |

## Gaps closed in phase 33
- REST: no matrix of every route → `Rest_Matrix_Test`.
- Multisite: orders, check-in and privacy tools → `Multisite_Orders_Test`.
- QR code had no test → `Qr_Code_Test`.
- The load job found the cleanup deleting items and reservations outside one
  transaction; fixed.

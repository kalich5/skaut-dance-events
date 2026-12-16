=== Skaut Dance Events ===
Contributors: kalich5
Tags: events, tickets, seating, reservations, bank transfer
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Event, seating, ticketing and bank-transfer payment management for scout dance events.

== Description ==

Skaut Dance Events sells seats and tickets for balls and dance events and
collects payment by bank transfer. It works on single sites and WordPress
Multisite (each site keeps its own data) and does not depend on WooCommerce.

* Hall templates with a visual editor; each event keeps its own copy.
* Seated and standing ticket types, whole-table purchase (atomic), sales
  windows; prices are always computed by the server.
* Public hall map and order blocks (no shortcodes), usable on phones and with
  a keyboard.
* 15-minute seat reservations, guest checkout, variable symbols, QR Platba.
* Bank statement CSV import (Fio or column mapping) with automatic matching;
  ambiguous payments are left for review, never marked paid automatically.
* Order administration, transactional emails with reminders, automatic
  overdue handling, check-in, overview, CSV exports.
* Roles for event, payment and check-in managers and viewers.
* Privacy: WordPress personal data export and erasure, anonymization of
  orders and events.

== Installation ==

1. Download `skaut-dance-events.zip` from the GitHub Release and upload it in
   Plugins → Add New → Upload Plugin, then activate it (network-wide on a
   network to provision every site).
2. In Dance Events → Settings enter the bank account, the account holder and
   the page with the Order block.
3. For reliable reminders and expiry, run WP-Cron from a real cron every
   five minutes.

The Czech organizer and operations guides are in `docs/guide/cs/` of the
repository.

== Frequently Asked Questions ==

= Does it need WooCommerce? =

No.

= Which banks are supported? =

Any bank that exports a CSV statement: Fio banka has a built-in format, other
banks use a column mapping.

= Can two people buy the same seat? =

No. Seats are held for 15 minutes in the database with row locks; a whole
table is reserved at once or not at all.

= What happens to the data when I delete the plugin? =

Tables are kept unless "Delete data on uninstall" is checked in the settings
of the site.

== Privacy ==

The plugin stores the buyer's name, email, phone and optional attendee names
with each order, on the site where the order was made. It adds its orders to
the WordPress personal data exporter and eraser, suggests text for the privacy
policy and lets managers anonymize orders after an event. Bank statement
imports store the counter-account and message of incoming payments. No data
is sent to third parties.

== Changelog ==

= 0.1.0 =
* First release: halls, events, ticket types, reservations, checkout, bank
  transfer with QR Platba, statement import and matching, order
  administration, emails, check-in, reports, exports, privacy tools.

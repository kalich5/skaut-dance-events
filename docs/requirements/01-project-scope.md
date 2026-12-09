# Requirement 01 — Project Scope

Skaut Dance Events is a WordPress 7+, PHP 8.3+ plugin for event, seating, ticket,
order and payment management.

The plugin must be WordPress Multisite compatible. It may be network-activated but
events operate on individual sites. All business data is site-specific. Use
`$wpdb->prefix`; never hardcode `wp_`.

Technical identifiers and documentation are English-first. User-facing strings use
WordPress i18n.

No WooCommerce dependency.

Use modular boundaries between domain/application logic, persistence, WordPress
integration, admin/public UI, REST, payments, email and reporting.

The server is authoritative for price, availability, reservations, event state,
ticket state, order state and payment state.

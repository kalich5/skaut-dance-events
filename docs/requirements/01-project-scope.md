# Requirement 01 — Project Scope

Skaut Dance Events is a WordPress 7+, PHP 8.3+ plugin for event, seating, ticket,
order and payment management.

The plugin must be WordPress Multisite compatible. It may be network-activated but
events operate on individual sites. All business data is site-specific. Use
`$wpdb->prefix`; never hardcode `wp_`.

Table provisioning (see ADR-0008): on network activation tables are created for
every existing site; a site created later gets its tables when it is initialized;
schema versions are also checked lazily per site so missed sites self-heal; when a
site is deleted its plugin tables are dropped.

Technical identifiers and documentation are English-first. User-facing strings use
WordPress i18n.

No WooCommerce dependency.

Use modular boundaries between domain/application logic, persistence, WordPress
integration, admin/public UI, REST, payments, email and reporting.

The server is authoritative for price, availability, reservations, event state,
ticket state, order state and payment state.

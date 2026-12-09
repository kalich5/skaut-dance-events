# ADR-0001 — Multisite Data Isolation

## Status
Accepted

## Decision
All plugin business tables are site-specific and use `{$wpdb->prefix}sd_`.

## Rationale
Events, orders, reservations and payments must never leak across WordPress sites.

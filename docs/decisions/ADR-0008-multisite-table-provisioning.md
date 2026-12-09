# ADR-0008 — Multisite Table Provisioning

## Status
Accepted

## Context
The plugin may be network-activated, and every site has its own
`{$wpdb->prefix}sd_` tables (ADR-0001). Requirements did not say when tables are
created for existing and new sites.

## Decision
- Network activation creates/migrates tables for every existing site.
- A site created later is provisioned when it is initialized (`wp_initialize_site`).
- Each site also checks its schema version lazily on load and migrates if needed,
  so sites missed by the above self-heal.
- Deleting a site (`wp_uninitialize_site`) drops its plugin tables.

## Alternatives
Lazy creation only (slower first load, admin screens may hit missing tables) or
forbidding network activation (worse UX for network admins).

## Consequences
Network activation on large networks iterates all sites; migrations must be
idempotent and safe to run concurrently.

## Related Requirements
01, 12

## Related Phases
01, 02

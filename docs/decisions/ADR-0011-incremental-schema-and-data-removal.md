# ADR-0011 — Incremental Schema and Data Removal Policy

## Status
Accepted

## Context
Phase 02 had to decide whether to create the whole schema up front and what
deleting the plugin does with data that includes financial records
(requirement 12: legally required financial records must not be destroyed just
to remove personal data).

## Decision
- **Incremental schema**: phase 02 ships only the migration framework. Each
  phase that first needs a table adds a migration; shipped migrations are never
  changed afterwards.
- **Uninstall** keeps all tables and the schema version by default. Tables are
  dropped only on sites where the option
  `skaut_dance_events_delete_data_on_uninstall` is true (default false, admin
  toggle in phase 04). On multisite the option is evaluated per site.
- **Site deletion** on a network drops that site's plugin tables, since WordPress
  deletes the whole site anyway (ADR-0008).

## Alternatives
Full schema in phase 02 (needs open decisions G2–G5 early, more rework);
uninstall never deleting data (leaves orphan tables) or always deleting (risk of
losing financial records).

## Consequences
The schema grows over many phases; every migration must be safe to run on sites
at any earlier version. Reinstalling after a default uninstall reuses the
existing data.

## Related Requirements
01, 02, 12

## Related Phases
02, 04, and every phase that adds tables

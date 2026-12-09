# ADR-0013 — Roles and Capabilities

## Status
Accepted

## Context
Requirement 12 listed five roles and nine suggested capabilities but no exact
mapping (audit gap G6). The plugin runs on multisite, where WordPress stores
roles per site.

## Decision
- Capability matrix as in requirement 12 (answered 2026-12-09):
  - Event Manager has full access to events, halls, ticket types, orders,
    **payments**, check-in, reports and export, but not settings. This
    deliberately replaces the original wording "without unrestricted payment
    access" (decision of the product owner).
  - Payment Manager: orders, payments, reports, export.
  - Check-in Manager: check-in only. Viewer: reports only, no export.
  - Administrator: everything, including settings.
- Code checks capabilities, never role names.
- Roles are installed per site with site provisioning and lazily when the
  matrix version changes; network super admins get every capability through
  WordPress core.
- Uninstall removes the plugin roles and all `sd_*` capabilities on every site;
  users who had only a plugin role keep their account without a role there.

## Alternatives
Event Manager with read-only or no payment access (stricter separation, but the
team running an event also handles its payments); export for Administrator only
or also for Viewer.

## Consequences
Payment data is visible to more people; audit notes on manual payment changes
(ADR-0007) become more important. Changing the matrix needs a `Roles::VERSION`
bump so existing sites update.

## Related Requirements
12

## Related Phases
04, and every phase adding screens, REST routes or exports

# ADR-0048 — Demo data from the admin

## Status
Accepted

## Context
Phase 38 (admin UAT) runs on the owner's WordPress hosting: nothing can be
installed on the work computer, and shared hosting often has no SSH or
WP-CLI, so `wp skaut-dance-events demo` (ADR-0043) cannot be used there.

## Decision
- Settings gets a **Demo data** section: **Create demo data** while the site
  has none, **Delete demo data** afterwards (`Demo_Actions`, `admin-post`,
  `sd_manage_settings`, a nonce per operation). It runs the same
  `Demo_Data` as the command: one `[DEMO]` event per site, no emails, delete
  removes the demo and nothing else.
- The section says it is for testing, not for a live site. No option hides it:
  only administrators see Settings, and the demo is marked and removable.
- The UAT script is `docs/uat/admin-uat.cs.md` (Czech, owner-run).

## Consequences
- Demo data can be created on any site by an administrator, including a live
  one by mistake; it is visible as `[DEMO]` and deleted in one click.

## Related Phases
- Phase 36 — Demo data; Phase 38 — Admin UAT

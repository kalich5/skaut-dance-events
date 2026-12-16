# Phase 36 — Demo Data

## Objective
Create safe demo data.

## Decisions (approved)
1. **WP-CLI only.** `wp skaut-dance-events demo create` and `wp skaut-dance-events
   demo delete`, registered only when WP-CLI runs; no admin screen or button.
   Works per site (`--url=` on multisite).
2. **Full scenario**, built through the production services (so prices,
   availability, variable symbols and transitions follow the real rules):
   a hall template with tables and seats, an event in Sales Open with the hall
   assigned, 2–3 ticket types (seated with a whole-table price, standing),
   orders in every state (pending payment, overdue, paid, cancelled; one whole
   table), imported payments (matched and one needing review), and a few
   check-ins. Fictional names, emails `@example.org`, fixed seed so the result
   is the same each time.
3. **No emails leave the site.** Emails queued for demo orders are removed
   from the queue (marked as not to be sent) before the command ends.
4. **Marked and removable.** Names start with `[DEMO]`; the created IDs are
   stored in the option `skaut_dance_events_demo`. `create` refuses when a demo
   exists; `delete` removes exactly the stored records (orders, items, sold
   seats, payments, check-ins, email queue entries, ticket types, event hall,
   event, hall template) in one transaction and nothing else.

## Tests
- Integration: create builds the scenario (counts per state, a review
  payment, check-ins), sends no email, refuses a second create; delete
  removes only demo records and leaves other events untouched; multisite:
  demo on one site does not touch another.
- CI smoke: run `demo create` and `demo delete` on the installed ZIP.

## Deliverables
- `src/Cli/` (command + demo builder), tests, ADR-0043-demo-data,
  `docs/guide/cs/provoz.md` (demo section), status.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/02-domain-model.md`
- `docs/requirements/03-events.md`
- `docs/requirements/04-halls-and-layout.md`
- `docs/requirements/05-ticket-types-and-pricing.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Implementation Rules
- Follow the established architecture.
- Keep business logic testable.
- Respect WordPress Multisite isolation.
- Add tests for important behavior.
- Never trust client-side business values.
- Do not introduce hidden dependencies.
- Document consequential decisions as ADRs.

## Out of Scope
Do not implement later phases except for minimal foundations explicitly required
by this phase.

## Compatibility and Tests

The supported runtime is **WordPress 7.0+ and PHP 8.3+**.

If this phase changes executable behavior, add or update automated tests. Tests
must remain compatible with the minimum supported versions.

When useful, inspect the existing **Skaut Documents** repository/tests for proven
WordPress testing patterns, fixtures, bootstrap and CI techniques. Use it only as
a reference; do not add it as a runtime dependency.

## Validation
Run applicable:
- PHPUnit
- PHPStan
- PHPCS/WPCS
- JS/TS lint/build
- security checks

Review the complete Git diff.

## Definition of Done
- implementation complete
- tests passing
- static analysis passing
- security reviewed
- Multisite reviewed where relevant
- documentation updated
- ADRs updated where relevant
- implementation status updated
- master current phase advanced
- no unrelated changes
- diff reviewed
- committed on a feature branch

## Completion Report
Report:
1. implementation
2. changed files
3. tests/results
4. static analysis
5. security considerations
6. ADRs
7. limitations
8. exact next phase

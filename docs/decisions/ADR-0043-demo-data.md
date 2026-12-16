# ADR-0043 — Demo data through WP-CLI

## Status
Accepted

## Context
Phase 36 asks for safe demo data for training, screenshots and user tests.
Product owner decisions of 2026-12-16: WP-CLI only, a full scenario, records
marked and removable.

## Decision
- `wp skaut-dance-events demo create|delete` (`src/Cli/Demo_Command.php`),
  registered only when WP-CLI runs; per site (`--url=` on multisite). No admin
  screen, so nobody creates demo data on a live site by a click.
- `Demo_Data` builds the scenario through the production services (hall
  template, event hall, ticket types, reservations, checkout, order service,
  statement import and matching, check-in), so prices, availability, variable
  symbols and transitions follow the real rules. Older orders are placed with
  a clock a week in the past, so one becomes overdue; the event does not
  auto-cancel, so it stays overdue.
- Scenario: `[DEMO] Sokolovna` with 8 tables of 8 seats; `[DEMO] Skautský ples`
  60 days ahead in Sales Open; seated (with a whole-table price), student and
  standing tickets; 8 orders: 3 paid (2 by matched bank payments, 1 in cash),
  1 overdue, 1 cancelled, 3 pending (one whole table); a statement with an
  unknown variable symbol and a partial payment left for review; 3 check-ins.
  Buyers are fictional, emails `demoN@example.org`.
- No email: after creation every email type of every demo order is stored as
  `skipped` in the queue; the unique (order, type) key also blocks reminders
  and overdue emails queued later.
- The record IDs (template, event, import batch) are kept in the option
  `skaut_dance_events_demo`, written right after the event is created, so a
  failed creation can still be deleted. `create` refuses while it exists;
  `delete` removes, in one transaction, the event's rows in every plugin
  table, the demo batch and its payments, the event and the template.
- The order expiry run during creation is the same as the five-minute cron and
  may also move other due orders of the site, as the cron would.

## Alternatives
- An admin button: rejected, too easy on a production site.
- Raw SQL fixtures: would bypass the rules the demo should show.

## Consequences
- The smoke job runs create and delete on the installed ZIP (single site and a
  second multisite site).
- A payment of another import linked by hand to a demo order is not deleted.

## Related Requirements
- `docs/requirements/14-testing-and-compatibility.md`

## Related Phases
- Phase 36 — Demo Data

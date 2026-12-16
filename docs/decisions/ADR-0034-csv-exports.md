# ADR-0034 — CSV Exports

## Status
Accepted

## Context
Requirement 11 asks for authorized CSV exports that respect permissions and
GDPR. Product owner decisions of 2026-12-16: orders, tickets, payments and
customers (check-in in phase 26); UTF-8 with BOM, `;` and decimal comma for
Czech Excel; buttons on the Overview, payments from the Payments screen with
its filter; a log of exports.

## Decision
- One admin-post action `skaut_dance_events_export` (`Admin\Export_Actions`):
  capability `sd_export_data`, a nonce bound to the type and event, then the
  file is streamed to `php://output` in batches of 500 rows (keyset by ID),
  with `no-store`, `nosniff` and `attachment` headers. Names:
  `<event-slug>-<type>-<date>.csv`, `payments-<date>.csv`.
- `Infrastructure\Csv\Csv_Writer`: BOM, `;`, CRLF, quotes when needed; money
  with a decimal comma; text starting with `=`, `+`, `-`, `@`, tab or CR is
  prefixed with `'` (CSV/formula injection). This also marks phone numbers
  starting with `+` as text.
- Exports: orders (contact, tickets, amount, due, created, paid/cancelled
  time from the order history), tickets (seat/table, attendee, price),
  customers (grouped by email, orders not cancelled), payments (the Payments
  screen filter).
- `Export_Log`: the last 50 exports (user, type, event, rows, time) in an
  option that is not autoloaded, shown on the Overview to users who may
  export; deleted on uninstall.

## Consequences
- In Excel the guarded values show the leading apostrophe.
- Exported files leave the system: the screen reminds users that they hold
  personal data.

## Related Requirements
11, 12

## Related Phases
25, 26, 30

# ADR-0022 — Reservations

## Status
Accepted

## Context
Phase 12 lets visitors hold seats, whole tables and standing tickets for
15 minutes (requirement 07) without double booking (ADR-0004). The product owner
decided on 2026-12-11: the engine plus public REST endpoints, a fixed duration
from creation, a per-event ticket limit with a per-IP rate limit, and a token in
a request header.

## Decision
- **Storage** (`Migration_0005_Reservations`): `sd_reservations` (token hash,
  expiry), `sd_reservation_items` (type, seat or table, quantity) and
  `sd_seat_holds` with the primary key (`event_id`, `seat_key`). The database
  itself refuses a second hold on a seat.
- **Atomicity**: an item and all its holds are written in one transaction with
  one `INSERT IGNORE`; if fewer rows than seats were stored, `Seat_Taken` rolls
  the whole item back, so a table is held entirely or not at all.
- **Limits**: inside the same transaction the reservation row is locked
  (`FOR UPDATE`) before its ticket count is compared with
  `sd_events.max_tickets` (1–100, default 20, event form); a standing type's
  row is locked before its active holds are compared with its capacity.
- **Duration**: fixed 15 minutes from creation, never extended.
- **Expiry**: every read filters on `expires_at`, and expired holds of the
  requested seats are deleted before inserting (lazy expiry). WP-Cron
  (`skaut_dance_events_reservation_cleanup`, every 5 minutes, scheduled on
  `init` per site, removed on deactivation of the site and on uninstall) only
  deletes old rows.
- **Ownership**: 256 random bits (`random_bytes`), returned once, stored as
  SHA-256, sent in `X-SDE-Reservation`. No cookie, so no CSRF surface. Missing,
  malformed, unknown, expired and foreign tokens all get the same 404.
- **Rules on the server**: a reservation can only hold what the public map
  shows as on sale (`Public_Hall_Map`, which now marks held seats `reserved`
  and subtracts held standing tickets). Prices in responses are a quote;
  checkout prices again (ADR-0003).
- **Rate limit**: creating reservations, 10 per 10 minutes per IP address and
  site (transients, `REMOTE_ADDR`), `429` with `Retry-After`.

## Consequences
- Concurrency rests on InnoDB keys and row locks; a true parallel load test is
  phase 32.
- The rate limit window is not atomic and uses `REMOTE_ADDR`; behind a
  reverse proxy all visitors share one limit (marked as shortcuts in code).
- Network deactivation unschedules only the current site; other sites keep a
  harmless job until uninstall.
- Orders (phase 15) will turn holds into sold seats.

## Related Requirements
02, 03, 07, 12, 13

## Related Phases
12, 13, 14, 15, 32

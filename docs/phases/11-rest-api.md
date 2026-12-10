# Phase 11 — REST API

## Objective
Lay a small, versioned REST foundation (`skaut-dance-events/v1`) that later
phases extend, and publish the public hall map read-only for custom frontends
(ADR-0015): the hall of a public event and its live availability, from the same
read model as the block (ADR-0020). Reservations, cart and checkout endpoints
come with phases 12–14.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/13-accessibility-and-performance.md` (payload size, no
  full-map reloads, no blind caching of availability)
- `docs/requirements/15-public-frontend-and-theming.md` (custom frontends)

Relevant ADRs: ADR-0001, ADR-0003, ADR-0012 (money), ADR-0013 (capabilities),
ADR-0015, ADR-0016 (layout format), ADR-0017 (hall editor REST),
ADR-0019, ADR-0020.

Also inspect `Infrastructure\Rest\Hall_Layout_Controller`, its tests and
`Application\Frontend\Public_Hall_Map`.

## Decisions (2026-12-10)
- **Scope**: the common foundation plus public read endpoints. No admin CRUD
  over REST (admin screens keep their forms).
- **Endpoints**: the hall and the availability separately — the hall changes
  rarely, the availability is live and small, so later refreshes (phase 13)
  do not reload the whole map.
- **Rate limiting**: not for reads; it comes with reservations (phase 12),
  where abuse matters. Public responses get cache headers: the hall briefly
  cacheable, the availability never.
- Recorded as ADR-0021.

## Deliverables

### 1. Foundation
- `Infrastructure\Rest\Rest_Api`: the namespace `skaut-dance-events/v1`, the
  positive-ID route pattern, and one place that turns application exceptions
  into `WP_Error` (`sde_not_found` 404, `sde_conflict` 409, `sde_invalid` 422
  with field/code, `sde_bad_request` 400, `sde_too_large` 413) — the existing
  `Hall_Layout_Controller` moves onto it without changing its contract.
- Route arguments declared with `args` (type, validation, sanitizing); every
  route has an explicit `permission_callback` (`__return_true` only for the
  public reads, documented).
- Error responses never reveal whether a non-public record exists: unknown and
  non-public events are both 404.

### 2. Public read endpoints
- `GET /events/{id}/hall` — public events only (Sales Open, Sales Paused,
  Closed):
  - `event`: `id`, `name`, `venue`, `starts_at`, `ends_at`, `sales_start`,
    `sales_end` (ISO 8601 UTC), `sales` (`open`/`not_started`/`paused`/`ended`).
    Internal notes are never included.
  - `hall`: the layout (ADR-0016 schema 1) or `null`.
  - `ticket_types`: public and active only — `id`, `name`, `description`,
    `kind`, `price` and `table_price` as `{ "amount": <minor units>,
    "currency": "CZK" }` (ADR-0012), `capacity` for standing types.
  - `seats`: `key`, `object_id`, `table_number`, `seat_number`, `row`, `label`,
    `ticket_type` (null when not for sale or the type is not public).
  - Header `Cache-Control: public, max-age=60`.
- `GET /events/{id}/availability`:
  - `sales`, `seats` (`key` → `available` | `unavailable`, only seats with a
    public type), `ticket_types` (`id` → available count).
  - Header `Cache-Control: no-store`.
- Both use `Public_Hall_Map` (one source of truth with the block); a JSON
  mapper per response keeps the domain out of the REST shape.

### 3. Documentation
- `docs/API.md`: endpoints, fields, errors, caching, versioning rule (fields
  are only added within v1; removals or changes mean v2).
- ADR-0021 — REST API foundation and public reads.
- `docs/ARCHITECTURE.md` — REST section.
- Status: 11 → DONE, 12 → READY; `MASTER.md` current phase → 12.

### 4. Tests (CI)
- Unit: the JSON mappers (money as minor units, hidden/inactive types left
  out, notes not exposed, seats of non-public types without a type).
- Integration (`rest_do_request`):
  - both routes for each event status (404 for Draft, Preparing, Archived and
    unknown IDs, the same body for both);
  - seat states, counts and cache headers;
  - invalid IDs (0, text) rejected by the route;
  - the hall editor routes behave as before (existing tests stay green);
  - multisite: an event ID of another site is 404.

## Out of Scope
Admin CRUD over REST; reservations, cart, checkout and order endpoints
(12–15); rate limiting (12); an event listing endpoint; authentication other
than WordPress cookies + nonce for admin routes; caching on the server.

## Acceptance Criteria
- All CI jobs green, including multisite.
- PHPCS, PHPStan clean.
- Public responses contain nothing the public map does not show.
- `docs/API.md` matches the responses (tests assert the documented keys).

## Compatibility and Tests
The supported runtime is **WordPress 7.0+ and PHP 8.3+**. Every change of
behavior has automated tests compatible with the minimum versions.

## Definition of Done
- implementation complete, tests and static analysis passing in CI
- security and Multisite reviewed
- documentation and ADR-0021 written, status updated, master phase advanced
- no unrelated changes; diff reviewed; committed on a feature branch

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

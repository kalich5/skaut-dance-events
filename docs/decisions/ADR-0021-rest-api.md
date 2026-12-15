# ADR-0021 — REST API Foundation and Public Reads

## Status
Accepted

## Context
Phase 11 lays the REST foundation (requirements 01, 12, 13, 15). Until now only
the hall editor used REST (ADR-0017). Custom frontends (ADR-0015) need the
public hall map without HTML. The product owner decided on 2026-12-10: a common
foundation plus public read endpoints only (no admin CRUD over REST), the hall
and its availability as separate endpoints, and no rate limiting for reads
(it comes with reservations in phase 12).

## Decision
- **Namespace** `skaut-dance-events/v1` (`Infrastructure\Rest\Rest_Api`).
  Within v1 fields are only added; removing or changing one means v2.
- **IDs** are matched by the route pattern (`[1-9][0-9]{0,18}`), so `0`, text
  or negative values never reach a callback (`rest_no_route`).
- **Errors** are built in one place: `sde_not_found` 404, `sde_bad_request`
  400, `sde_conflict` 409, `sde_too_large` 413, 422 with details. The hall
  editor controller uses them; its contract is unchanged.
- **Public reads**: `GET /events/{id}/hall` and `GET /events/{id}/availability`
  with `permission_callback => __return_true`. Both read `Public_Hall_Map`,
  the same read model as the block (ADR-0020), so the API never shows more
  than the public map. Unknown and non-public events get the same 404.
- **Shape**: `Hall_Map_Json` maps the read model; money as
  `{ amount: <minor units>, currency }` (ADR-0012), times as ISO 8601 UTC,
  never event notes. Documented in `docs/API.md`.
- **Caching**: the hall `Cache-Control: public, max-age=60`; the availability
  `no-store`, because it is live.

## Consequences
- Later phases add their routes on the same namespace and errors.
- A cached hall can lag a minute behind an admin change; the availability
  is always fresh.
- Reads are not rate limited; abuse costs a few queries per request.

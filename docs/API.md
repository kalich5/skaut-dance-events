# REST API

Namespace: `/wp-json/skaut-dance-events/v1` (ADR-0021). Within v1 fields are
only added; removing or changing one means v2. Data belongs to the current site
of a multisite network.

## Errors

| Code | Status | When |
|---|---|---|
| `rest_no_route` | 404 | The ID is not a positive integer. |
| `sde_not_found` | 404 | The record does not exist or is not public. |
| `sde_bad_request` | 400 | The body is not the expected JSON. |
| `sde_conflict` | 409 | The record changed since it was read (`version`). |
| `sde_too_large` | 413 | The body is over the limit. |
| `sde_invalid_*` | 422 | Valid JSON with invalid values; details in `data`. |

## Public

No authentication. An event is public in Sales Open, Sales Paused and Closed;
otherwise both routes answer `sde_not_found`.

### `GET /events/{id}/hall`

`Cache-Control: public, max-age=60`.

```json
{
  "event": {
    "id": 12, "name": "Ples", "venue": "Sokolovna",
    "starts_at": "2027-03-01T19:00:00Z", "ends_at": "2027-03-02T02:00:00Z",
    "sales_start": null, "sales_end": null,
    "sales": "open"
  },
  "hall": { "schema": 1, "width": 2000, "height": 1500, "objects": [] },
  "ticket_types": [
    {
      "id": 3, "name": "Standard", "description": "", "kind": "seated",
      "price": { "amount": 35000, "currency": "CZK" },
      "table_price": null, "capacity": null
    }
  ],
  "seats": [
    { "key": "t1:1", "object_id": "t1", "table_number": 1, "seat_number": 1,
      "row": null, "label": null, "ticket_type": 3 }
  ]
}
```

- `sales`: `open`, `not_started`, `paused` or `ended`.
- `hall`: the layout (ADR-0016), or `null` when the event has no hall.
- `ticket_types`: public, active types only. Money in minor units (haléře).
  `capacity` only for `standing` types.
- `seats`: every seat of the hall; `ticket_type` is `null` when the seat is
  not for sale.

### `GET /events/{id}/availability`

`Cache-Control: no-store`. Small; poll this, not the hall.

```json
{
  "sales": "open",
  "seats": { "t1:1": "available", "t1:2": "unavailable" },
  "ticket_types": [ { "id": 3, "available": 8 } ]
}
```

- `seats`: only seats with a public type, `available` or `unavailable`.
- `ticket_types[].available`: seats, or standing tickets, that can be bought.

## Admin

`GET`/`PUT /hall-templates/{id}/layout` — the hall editor (ADR-0017),
capability `sd_manage_halls`, cookie + `wp_rest` nonce.

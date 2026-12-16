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
| `sde_seat_taken` | 409 | Another reservation holds the seat. |
| `sde_invalid_reservation` | 422 | The rule in `data.error`: `not_on_sale`, `not_a_table`, `quantity`, `limit_exceeded`, `capacity`. |
| `sde_invalid_order` | 422 | Checkout data: `data.field` (`first_name`, `last_name`, `email`, `phone`, `consent`, `items`, `attendees.<key>`) and `data.error` (`required`, `invalid`, `too_long`). |
| `sde_rate_limited` | 429 | Too many attempts; see `Retry-After`. |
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
  "seats": { "t1:1": "available", "t1:2": "reserved", "t1:3": "unavailable" },
  "ticket_types": [ { "id": 3, "available": 8 } ]
}
```

- `seats`: only seats with a public type: `available`, `reserved` (held by a
  reservation) or `unavailable`.
- `ticket_types[].available`: seats, or standing tickets, that can be bought.

## Reservations

Public; the token is the permission (ADR-0022). A reservation holds its items
for 15 minutes from creation; it is not extended. All responses
`Cache-Control: no-store`.

### `POST /events/{id}/reservations`

`201` `{ "token": "<64 hex>", "reservation": {…} }`. The token is shown only
here; send it back as the header `X-SDE-Reservation`. Rate limited to 10 per
10 minutes per IP address.

### `GET /reservations/current`, `DELETE /reservations/current`

The reservation, or `{ "released": true }`. Missing, unknown and expired
tokens: `404`.

### `POST /reservations/current/items`

Exactly one of `{ "seat": "t1:3" }`, `{ "table": "t1" }` (every seat of the
table, or nothing), `{ "ticket_type": 5, "quantity": 2 }` (standing).

### `DELETE /reservations/current/items/{item}`

Releases one item.

### The reservation

```json
{
  "event": 12,
  "expires_at": "2026-12-11T10:15:00Z",
  "ticket_count": 9,
  "items": [
    { "id": 7, "kind": "table", "ticket_type": 3, "object_id": "t1",
      "seats": ["t1:1", "t1:2"], "quantity": 8,
      "price": { "amount": 250000, "currency": "CZK" } }
  ],
  "total": { "amount": 250000, "currency": "CZK" }
}
```

`kind` is `seat`, `table` or `standing`. Prices are a quote for display;
checkout prices again.

### `POST /reservations/current/checkout`

Turns the reservation into an order (ADR-0024). Rate limited like
reservations.

```json
{
  "customer": { "first_name": "Jana", "last_name": "Nováková",
                "email": "jana@example.org", "phone": "+420 777 123 456" },
  "attendees": { "t1:3": "Eva Malá", "7-1": "Petr" },
  "consent": true
}
```

`attendees` are optional, keyed by seat, or `<item>-<n>` for the n-th
standing ticket of an item. `201`:

```json
{ "variable_symbol": "2026000001", "status": "pending_payment",
  "total": { "amount": 320000, "currency": "CZK" },
  "due_at": "2026-12-18T10:00:00Z",
  "payment": { "account": "19-2000145399/0800",
               "iban": "CZ6508000000192000145399", "holder": "Skaut Praha",
               "message": "Ples 2026 2026000001", "qr_svg": "<svg …>" } }
```

`payment` is `null` when the site has no bank account (ADR-0026).

Then the reservation no longer exists (`404`). A seat lost meanwhile → `409`.

## Admin

`GET`/`PUT /hall-templates/{id}/layout` — the hall editor (ADR-0017),
capability `sd_manage_halls`, cookie + `wp_rest` nonce.

## Check-in

Capability `sd_manage_checkin`, cookie + `wp_rest` nonce (ADR-0046).

`POST /checkin/scan` — body `{ "event": 5, "code": "SDE1.5.12.…" }`. Shows the
order of a QR code (ADR-0047); checks nothing in. Answer `200`:

```json
{
  "result": "ready",
  "message": "Paid – confirm who is here",
  "order": {
    "holder": "Eva Malá",
    "line": "VS 2027000012 · 2 tickets",
    "tickets": [
      { "id": 124, "label": "Adult · t2:1", "checked_in": false, "state": "Paid, not checked in" }
    ]
  }
}
```

`result` is `ready` (paid, someone not in), `duplicate` (all in), `unpaid`,
`other_event` or `invalid`; `order` is null for `invalid` and `other_event`.
Ten invalid codes in 10 minutes per user answer `429`.

`POST /checkin/tickets` — body `{ "event": 5, "items": [124, 125] }` (1–50).
Checks in each confirmed ticket under the usual rules; answer
`{ "checked_in": 2, "message": "2 tickets checked in." }`.

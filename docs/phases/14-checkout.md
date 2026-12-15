# Phase 14 — Checkout

## Objective
Implement guest checkout and secure order creation.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/06-orders-and-checkout.md`
- `docs/requirements/07-reservations.md`
- `docs/requirements/12-security-and-gdpr.md`
- `docs/requirements/15-public-frontend-and-theming.md` (ADR-0015)

Also inspect relevant source code, tests and ADRs.

Relevant ADRs: ADR-0003, ADR-0004, ADR-0005 (variable symbol), ADR-0006
(order lifecycle), ADR-0012 (money), ADR-0019, ADR-0022, ADR-0023.

## Decisions (2026-12-15)
- **Scope**: checkout creates the order with its items, sold seats and its
  variable symbol (moved here from phase 16). Status transitions, deadline
  handling and cancellation stay in phase 15.
- **Form**: inside the hall map block; "Continue" in the cart opens it.
- **Attendees**: an optional name field per ticket.
- **Consent**: a required checkbox linking the site's privacy policy page;
  the consent time is stored with the order.
- Recorded as ADR-0024.

## Deliverables

### 1. Schema (`Migration_0006_Orders`)
- `sd_orders`: `id`, `event_id`, `variable_symbol` (unique), `status`,
  `first_name`, `last_name`, `email`, `phone`, `total_amount`, `currency`,
  `due_at`, `consented_at`, `access_token_hash` (unique; for the guest order
  link of later phases), `created_at`, `version`.
- `sd_order_items`: `id`, `order_id`, `ticket_type_id`, `type_name`,
  `seat_key` (null for standing), `table_id`, `whole_table`, `unit_amount`,
  `attendee_name` — one row per ticket, prices and names copied (history).
- `sd_sold_seats`: primary key (`event_id`, `seat_key`), `order_id` — the
  database refuses selling a seat twice.
- `sd_variable_symbols`: (`year`, `last`) — per-site sequence, incremented
  under a row lock (ADR-0005).

### 2. Domain and application
- `Domain\Order\Order`, `Order_Item`, `Customer` (validation: names 1–100
  chars, email `is_email`, phone digits/spaces/`+`, 6–20 chars; attendee
  name ≤ 100 chars).
- `Application\Order\Checkout_Service::checkout(token, customer,
  attendees, consent)`:
  - loads the reservation by token (404 if missing or expired), checks the
    event is still on sale and every type still on sale;
  - prices every ticket again on the server (`Price_Calculator`, whole-table
    price spread over its seats so the order total is exact);
  - in one transaction: locks the reservation, takes the next variable
    symbol, inserts order, items and sold seats (duplicate key →
    `Seat_Taken`), counts standing tickets against capacity, deletes the
    reservation; returns the order and a one-time access token.
- `Public_Hall_Map`: sold seats become unavailable, standing availability
  subtracts sold tickets.

### 3. REST
- `POST /reservations/current/checkout` (token header) with `customer`
  (`first_name`, `last_name`, `email`, `phone`), `attendees` (seat key or
  item → name), `consent: true` → `201` with variable symbol, total, due date
  and status. Errors: `404`, `409 sde_seat_taken`,
  `422 sde_invalid_order` with field codes, `422 sde_invalid_reservation`.
  Rate limited per IP like reservations. `Cache-Control: no-store`.

### 4. Block and script
- Checkout form in the hall map block (template): customer fields with
  labels and `autocomplete`, attendee name per ticket, consent checkbox with
  the privacy page link (`get_privacy_policy_url()`), submit; field errors
  next to the fields and in the status region; the reservation timer stays
  visible. After success: a confirmation with the variable symbol, amount and
  due date; the stored token is removed.

### 5. Admin
- Nothing new; the order list comes with phase 15.

### 6. Documentation
- ADR-0024 — checkout and orders; ADR-0005 note (sequence implemented);
  `docs/API.md`; `docs/ARCHITECTURE.md`; README.
- Phase 16 file: variable symbol generation done here; the phase keeps the
  remaining payment-reference work or is merged into 17.
- Status: 14 → DONE, 15 → READY; `MASTER.md` current phase → 15.

### 7. Tests
- Unit: customer validation, whole-table price spread, variable symbol
  sequence formatting.
- Integration: checkout of seats, a whole table and standing tickets;
  prices recomputed (a changed type price before sales is refused because
  types lock after Sales Open, so the quote equals the order); sold seats
  block other reservations and show unavailable; a seat sold meanwhile →
  `409` and nothing stored; expired reservation → `404`; missing consent or
  bad email → `422`; sequential variable symbols, new year restarts at 1;
  multisite: separate sequences and orders per site; REST status codes and
  `no-store`; escaping of the confirmation.
- JS: form serialisation and error mapping.

## Out of Scope
Order status changes, deadlines, cancellation and releasing sold seats (15);
emails (later phase); payment instructions and QR (17); the guest order page;
admin order list.

## Acceptance Criteria
- A visitor turns a reservation into an order with a unique variable symbol;
  no seat can be sold twice; prices come only from the server.
- Customer data is validated and escaped; consent is required and stored.
- All CI jobs green, PHPCS, PHPStan, ESLint and type check clean.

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

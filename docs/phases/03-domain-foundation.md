# Phase 03 — Domain Foundation

## Objective
Provide the decided, framework-free building blocks the later phases share:
money, currency, variable symbols, order statuses and their transitions, a
clock, entity IDs and domain exceptions, plus the documented boundaries between
`Domain`, `Application` and `Infrastructure`. Entities whose rules are still
open (G1–G4) are **not** created here; each arrives with its table in the
phase that first uses it (decision 2026-12-09).

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`
- `docs/ARCHITECTURE.md`, `docs/TESTING.md`

Relevant requirements:
- `docs/requirements/01-project-scope.md`
- `docs/requirements/02-domain-model.md`
- `docs/requirements/06-orders-and-checkout.md` (order statuses, transitions)
- `docs/requirements/08-payments.md` (currency, exact money)
- `docs/requirements/14-testing-and-compatibility.md`

Relevant ADRs: ADR-0003, ADR-0005, ADR-0006, ADR-0011.

## Deliverables

### 1. Money (`SkautDance\Events\Domain\Money`) — ADR-0012
- `Currency` — ISO 4217 code (`[A-Z]{3}`), with its number of minor units;
  only `CZK` (2) is supported in the MVP, others are rejected.
- `Money` — immutable: integer amount in minor units (haléře) + `Currency`.
  - Never negative; construction from a float is impossible (int only).
  - `add`, `subtract` (rejects a negative result), `multiply( int $quantity )`
    (rejects negative quantity), `equals`, `compare`, `is_zero`.
  - Operations across different currencies throw.
  - Overflow beyond `PHP_INT_MAX` throws instead of turning into a float.
  - No display formatting (UI phases use WordPress i18n number formatting).

### 2. Variable symbol (`Domain\Payment\Variable_Symbol`) — ADR-0005
- Value object for `YYYYNNNNNN`: year (2000–9999) + sequence (1–999 999).
- `from_parts( int $year, int $sequence )`, `from_string( string )` (exactly
  10 digits, valid year and sequence), `year()`, `sequence()`, `__toString()`.
- Allocation of the next number (concurrency-safe, per site and year) is phase 16.

### 3. Order status (`Domain\Order\Order_Status`) — ADR-0006
- Backed enum: `pending_payment`, `overdue`, `paid`, `cancelled`.
- `can_transition_to( Order_Status )` and `transition_to()` (throws
  `Invalid_Order_Transition`) with exactly the transitions of requirement 06:
  - Pending Payment → Paid | Overdue | Cancelled
  - Overdue → Paid | Pending Payment | Cancelled
  - Paid → Cancelled
  - Cancelled → nothing
- Who may perform a transition (e.g. Paid → Cancelled admin-only) is enforced
  in the application layer (phases 15, 21), not here.

### 4. Time (`Application\Clock`)
- `Clock` interface: `now(): DateTimeImmutable` in the site timezone.
- `Infrastructure\WordPress\WordPress_Clock` using `current_datetime()`.
- Tests use a fixed clock; domain code receives times as arguments.

### 5. IDs and exceptions (`Domain\Shared`)
- `Entity_Id` — abstract, positive integer (`> 0`), `value()`, `equals()`
  only for the same concrete class. Concrete IDs (`Event_Id`, `Order_Id`, …)
  are added with their entities.
- `Domain_Exception` — base class (extends `DomainException`) for all domain
  rule violations; specific exceptions extend it.

### 6. Boundaries (documentation, no code)
`docs/ARCHITECTURE.md` section "Domain and application":
- `Domain` uses no WordPress functions and no globals; it is unit-tested
  without WordPress.
- Repository interfaces live in `Application`, implementations in
  `Infrastructure\Persistence` using `Table_Names` and prepared SQL; they act
  on the current site only (Multisite isolation, ADR-0001).
- Use cases in `Application` validate input, load state from repositories and
  never take prices, availability or states from the client (ADR-0003).
- Money is stored as two columns: `BIGINT UNSIGNED` minor units + `CHAR(3)`
  currency.

### 7. Tests (CI, ADR-0010)
- Unit: `Money` (arithmetic, negative and overflow rejection, currency
  mismatch, int-only), `Currency` (CZK accepted, unknown/malformed rejected),
  `Variable_Symbol` (parts and string round-trip, boundaries 1 and 999 999,
  invalid lengths/years/zero), `Order_Status` (full transition matrix: every
  allowed and every forbidden pair), `Entity_Id` (positive only, equality by
  class).
- Integration: `WordPress_Clock` returns the site timezone
  (`timezone_string` option).
- PHPStan level 8 must also confirm `Domain` uses no WordPress functions
  (checked by a unit test that scans `src/Domain` for calls to WP functions is
  **not** added — kept as a review rule to avoid brittle tests).

### 8. Documentation
- `docs/ARCHITECTURE.md` — domain and application section (above).
- ADR-0012 — money representation (integer minor units + ISO currency code,
  CZK only in MVP, storage columns).
- Status: 03 → DONE, 04 → READY; `MASTER.md` current phase → 04.

## Out of Scope
- Entities and tables: Event, Hall, Ticket Type, Reservation, Order, Payment, …
  (their phases).
- Variable symbol allocation (phase 16), order transition permissions and
  scheduling (phases 15, 21), money formatting and QR amount format (phase 17).
- Currencies other than CZK (G9).

## Acceptance Criteria
- All CI jobs green, including multisite with `--fail-on-skipped`.
- PHPCS and PHPStan level 8 clean, no baseline.
- No `float` in any money code path; no WordPress function in `src/Domain`.
- The order status transition matrix exactly matches requirement 06.

## Validation
- Green CI run linked in the completion report.
- Review the complete Git diff.
- Security review: no floats for money, overflow handling, strict parsing of
  variable symbols (they come from bank CSV files later).

## Definition of Done
- deliverables complete and acceptance criteria met
- documentation, ADR, status and master current phase updated
- no unrelated changes; diff reviewed
- committed on a feature branch, pushed, CI green

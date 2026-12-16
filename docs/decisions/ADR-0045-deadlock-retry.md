# ADR-0045 — Retry of deadlocked transactions

## Status
Accepted

## Context
The load test `full_sale` (ADR-0041) once failed 1 of 20 parallel buyers with
"The seats could not be held": the seat hold INSERT IGNORE was chosen as an
InnoDB deadlock victim (gap locks on the `seat_holds` unique key), despite the
ordered `FOR UPDATE` on the event seats. A buyer would get an error instead of
the seats or a clear refusal. Found by the phase 37 CI run, fixed on the
product owner's request of 2026-12-16.

## Decision
`Wpdb_Transaction::run()` runs the work again when it failed and the last
MySQL error is a deadlock (1213, "Deadlock found"), at most 3 runs in all, with
a short random back-off. InnoDB has already rolled the victim back; every
caller's work only touches the database and assigns its results afresh, so a
new run is safe. Other failures, lock wait timeouts included (they already
waited 50 s), are rethrown at once as before.

## Consequences
- Parallel holds and checkouts survive rare deadlocks without user-visible errors.
- New transaction work must stay free of side effects outside the database.
- `Savepoint_Transaction` (tests) does not retry.

## Related Phases
- Phase 37 — Real World Test (found), ADR-0041 load tests

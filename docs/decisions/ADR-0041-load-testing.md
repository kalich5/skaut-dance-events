# ADR-0041 — Parallel load tests and seat locking order

## Status
Accepted

## Context
Requirement 07 forbids double booking and requires atomic whole-table
reservations. Integration tests run in one connection and cannot show races.
Product owner decisions of 2026-12-16: parallel PHP processes against the
MySQL of CI, four scenario groups, a CI job on every push.

## Decision
- `tests/Load/run.php` boots WordPress once (lazy migration), prepares
  committed data per scenario, starts 20 workers (`proc_open`) that wait for
  one start time and run one step with the production wiring (real
  transactions, fixed clock), then checks invariants. Results and timings are
  printed as GitHub annotations; any error outcome fails the job.
- Scenarios: same seat; a table against its single seats; checkout against
  the expiry cleanup; parallel sale of a 300-seat event; parallel import and
  matching of one statement.
- Fixes found by the run (phases 32 and 33):
  - the lazy expiry deleted holds by range, which gap-locked free seats and
    made parallel holds of one seat deadlock; it now deletes existing expired
    holds by key;
  - a table and its single seats deadlocked in `INSERT IGNORE`; a hold now
    locks its `event_seats` rows in key order first, so overlapping holds
    queue instead;
  - the expiry cleanup deleted items and reservations outside one
    transaction, so a checkout could see a reservation without items; it
    now runs in one transaction.

## Consequences
- Holds of overlapping seats are serialised per seat; holds of different
  seats stay parallel.
- Timing is informative only; the job fails on invariants and errors.
- HTTP, PHP-FPM and web server limits are not covered.

## Related Requirements
07, 13

## Related Phases
32

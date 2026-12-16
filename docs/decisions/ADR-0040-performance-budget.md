# ADR-0040 — Query-count budget instead of timing benchmarks

## Status
Accepted

## Context
Requirement 13 targets events of 200–300 seats and asks to avoid N+1 queries,
oversized REST payloads and uncontrolled polling. Timing benchmarks are
unstable in CI. Product owner decisions of 2026-12-16: count queries in tests,
fix N+1 and missing indexes now, cap the map JSON size.

## Decision
- An integration test runs the main paths on an event of 30 and of 300 seats;
  the large one may not make more queries than the small one (per order for
  per-order writes).
- The public map JSON of 300 seats must stay under 150 kB.
- Missing index added: `orders (status, due_at)`.
- Live availability is never cached.

## Consequences
- N+1 regressions fail CI; slow queries without an index are not detected by
  the count and need review when queries change.

## Related Requirements
13

## Related Phases
31

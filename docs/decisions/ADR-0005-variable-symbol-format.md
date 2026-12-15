# ADR-0005 — Variable Symbol Format

## Status
Accepted

## Decision
Variable symbols use `YYYYNNNNNN`, e.g. `2027000001`. The sequence is shared across
all events on the site within a calendar year and numbers are never reused.

`YYYY` is the calendar year in which the order is created (site timezone), not the
year of the event. Orders for one event may therefore carry symbols from two
years (e.g. a January ball sold from December); the sequence stays independent of
events and collision-free.

## Implementation
Generated at checkout since phase 14 (ADR-0024): `sd_variable_symbols` holds
the last number per year, advanced atomically in the order transaction.

# Skaut Dance Events

WordPress Multisite-compatible event, hall, seating, ticketing, order and
bank-transfer payment management plugin for scout dance/ball events.

## Start here
1. `CLAUDE.md`
2. `docs/MASTER.md`
3. `docs/IMPLEMENTATION-STATUS.md`
4. the current phase file named in `docs/MASTER.md`

The project is intentionally implemented phase-by-phase.

Architecture: `docs/ARCHITECTURE.md`. Tests and CI: `docs/TESTING.md`.

The admin hall editor is TypeScript built with `@wordpress/scripts`:
`npm ci && npm run build` (output in `build/`, which a release package must
include).

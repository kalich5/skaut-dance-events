# Phase 27 — Accessibility

## Objective
Complete accessibility requirements.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/13-accessibility-and-performance.md`

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Target WCAG 2.2 AA.
- Scope: the public part (hall map block, cart and checkout, Order block) and
  the Check-in screen; other admin screens only obvious fixes (labels,
  status text).
- Automated checks with axe-core (`jest-axe`, dev dependency only) on the
  rendered HTML in the JS tests, run in CI.
- To be recorded as ADR-0036.

## Detailed Scope
Audit, then fix what fails, for each part:
- **Hall map**: every seat reachable and operable by keyboard (roving
  tabindex or a list alternative), visible focus (2.4.7, 2.4.11), accessible
  name with seat, type, price and state; states not by colour only (1.4.1);
  text/graphics contrast (1.4.3, 1.4.11); zoom/pan buttons with names;
  target size ≥ 24 px (2.5.8); the seat table as the non-visual alternative.
- **Cart and checkout**: labels and `autocomplete` on fields (1.3.5),
  errors linked with `aria-describedby` and announced, focus moved to the
  first error, reservation timer announced politely (not every second),
  status messages in a live region (4.1.3), no keyboard traps.
- **Order block**: headings, table headers, QR with a text alternative
  (payment details already as text).
- **Check-in screen**: notices with `role=status/alert`, buttons with the
  ticket in their accessible name, focus after redirect on the notice.
- Reduced motion respected for any animation.

## Tests
- JS: `jest-axe` over the map, cart and checkout markup (no violations),
  keyboard tests for the map (arrows/Enter/Space).
- PHP integration: accessible names in the rendered block and check-in
  screen.
- Manual checklist in the ADR (screen reader smoke test is out of CI).

## Out of scope here
Admin hall editor (canvas) beyond labels; responsive layout (phase 28).

## Implementation Rules
- Follow the established architecture.
- Keep business logic testable.
- Respect WordPress Multisite isolation.
- Add tests for important behavior.
- Never trust client-side business values.
- Do not introduce hidden dependencies.
- Document consequential decisions as ADRs.

## Out of Scope
Do not implement later phases except for minimal foundations explicitly required
by this phase.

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

# Phase 28 — Responsive Ux

## Objective
Complete responsive and touch UX.

## Required Context
Read:
- `CLAUDE.md`
- `docs/MASTER.md`
- `docs/IMPLEMENTATION-STATUS.md`

Relevant requirements:
- `docs/requirements/13-accessibility-and-performance.md`
- `docs/requirements/15-public-frontend-and-theming.md` (ADR-0015)

Also inspect relevant source code, tests and ADRs.

## Scope
Implement only what is required for this phase. Preserve previous behavior and avoid
unrelated refactoring.

## Decisions (product owner, 2026-12-16)
- Touch pan and pinch zoom of the map already exist (ADR-0020); keep them.
- Sticky cart bar on narrow screens.
- Tables collapse into cards on narrow screens, pure CSS.
- Verification: manual check at 375 / 768 / 1280 px in the built-in browser
  plus a checklist in the ADR; JS behaviour tested in jsdom. No new
  dependencies.
- To be recorded as ADR-0037.

## Detailed Scope
- **Cart bar** (hall map block, below ~782 px): a bar fixed to the bottom
  of the viewport while the cart has items and the cart section is not on
  screen (IntersectionObserver): number of items, total, remaining time and
  a button that scrolls to and focuses the cart. Hidden when the cart is
  visible or empty; respects safe-area insets; not a live region (the
  existing status region announces changes); reduced motion: no slide-in.
- **Ticket types table and Order block table** (below ~600 px): each row
  becomes a card, cells labelled with their column header via a
  `data-label` attribute printed by the templates; the header row is
  visually hidden but kept for screen readers.
- **Checkout form and payment details**: single column, inputs full width,
  QR code scaled to the width, the payment `dl` stacks label above value.
- **Check-in screen**: check at 375 px (already phone-first in phase 26).
- Template overrides: the new `data-label` attributes and the bar markup
  are documented in the template headers as part of the contract.

## Tests
- JS (jsdom): the bar shows count/total and hides when the cart is empty;
  its button focuses the cart; axe still passes with the bar.
- PHP integration: tables carry `data-label` on cells.
- Manual checklist (ADR-0037): 375, 768, 1280 px; pinch/pan; landscape phone.

## Out of scope here
Visual regression testing in CI; admin screens other than Check-in.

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

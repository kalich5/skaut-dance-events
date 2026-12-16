# ADR-0036 — Accessibility

## Status
Accepted

## Context
Requirement 13 asks for keyboard navigation, visible focus, labels, status
text, contrast, non-colour states and accessible SVG interaction. Product
owner decisions of 2026-12-16: target WCAG 2.2 AA; scope is the public part
(hall map, cart, checkout, Order block) and the Check-in screen; automated
checks with axe-core.

## Decision
- Most criteria were met by earlier phases (ADR-0020, 0023, 0024, 0031,
  0035): labelled controls, `role=status` messages, states by outline and
  cross besides colour, table alternative to the map, `autocomplete` on
  checkout fields, QR with alt text and the payment details as text.
- Hall map uses a roving tabindex: one tab stop, arrow keys / Home / End
  move between seats and table buttons in document order, Enter or Space
  selects; the SVG description says so.
- After a failed checkout the first invalid field (in form order) gets the
  focus.
- The reservation timer is not a live region; the status region announces
  once, two minutes before the hold ends.
- Check-in buttons carry the ticket holder in their accessible name.
- Tests: `assets/src/hall-map/a11y.test.ts` runs axe-core (WCAG 2.0–2.2
  A/AA tags) in jsdom over a fixture of the block markup and checks the
  keyboard model; PHP integration tests assert accessible names. `jsdom`
  and `axe-core` are dev dependencies only.

## Consequences
- The fixture can drift from `templates/hall-map.php`; it says so in its
  header. Colour contrast is not computed in jsdom and depends on the
  theme's presets (`--sde-*`).
- Arrow keys follow document order, not geometry.
- Seat circles scale with the map; at small widths the zoom controls or the
  table are the way to reach targets of at least 24 px (2.5.8).
- Manual check before release: keyboard only run through select → checkout,
  and a screen reader smoke test (NVDA/VoiceOver).

## Related Requirements
13

## Related Phases
27

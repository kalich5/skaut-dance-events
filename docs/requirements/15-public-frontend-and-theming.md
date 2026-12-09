# Requirement 15 — Public Frontend and Theming

Added 2026-12-09 (product owner). Decision: ADR-0015.

## Goal
The public parts (event overview, hall map, cart, checkout, order status) must
fit into very different WordPress sites without per-site styling work, and must
allow a completely different presentation where a site wants one.

Reference sites that must look native with no custom CSS:
- Dobrý skautský web (DSW, https://dobryweb.skaut.cz/) — classic theme
  (Chaplin) with DSW colour presets.
- Skautský ples (https://skautske-tancovani.cz/ples) — GeneratePress child
  theme on a multisite network.
Neither is a dependency; nothing may be specific to them.

## Requirements
1. **Theme-derived look.** Colours, fonts and spacing come from the active theme:
   plugin CSS custom properties (`--sde-*`) default to WordPress global style
   presets (`--wp--preset--color--*`, `--wp--preset--font-family--*`,
   `--wp--preset--spacing--*`) and then to neutral fallbacks. Text inherits the
   theme font. No fixed brand colours.
2. **Minimal plugin CSS.** Only layout and component structure (hall map,
   seat states, cart, forms, messages). Low specificity (`:where()`), stable
   prefixed class names (`sde-…`, BEM-style), no `!important`, no global
   element selectors, no CSS frameworks. Loaded only on pages that use the
   plugin output.
3. **Embedding.** Dynamic (server-rendered) blocks are the primary way to place
   public parts on a page; every block has an equivalent shortcode for classic
   editors and page builders. Works in classic and block themes.
4. **Customisable presentation.**
   - Seat and status colours (free, selected, reserved, sold, unavailable) are
     CSS custom properties; states never rely on colour alone (requirement 13).
   - Public HTML templates can be overridden from the theme
     (`<theme>/skaut-dance-events/<template>.php`, child theme first).
   - Filters for labels/markup where templates are too coarse; template output
     stays escaped.
   - A fully custom frontend can use the public REST API (phase 11); the
     server stays authoritative for prices, availability and state (ADR-0003).
5. **Accessibility.** Theme-derived colours must still meet WCAG 2.2 AA
   contrast for plugin-controlled elements; where a theme preset would fail,
   the plugin keeps a readable fallback (e.g. its own focus outline).
6. **Responsive** from small phones to desktop; touch pan/zoom of the hall map
   (requirement 13).
7. **Multisite.** Each site uses its own theme; nothing is shared or cached
   across sites.
8. **Translations.** All public strings use text domain `skaut-dance-events`.

## Out of scope
A plugin settings screen for colours or a visual style editor; bundled themes.

## Acceptance
Visual check of the public parts on both reference themes and a default block
theme (Twenty Twenty-Five) without custom CSS; automated tests for template
override lookup, shortcode/block parity and escaping.

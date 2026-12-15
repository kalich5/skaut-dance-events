# ADR-0015 — Public Frontend Theming and Embedding

## Status
Accepted

## Context
The public parts must look native on Scout sites such as Dobrý skautský web
(classic Chaplin theme) and the Skautský ples site (GeneratePress child theme),
but the plugin must stay generic and allow different implementations
(requirement 15). Both reference themes expose WordPress global style presets
as `--wp--preset--*` CSS custom properties.

## Decision
- The plugin styles its output through its own `--sde-*` custom properties whose
  defaults chain to `--wp--preset--*` variables and then to neutral fallbacks;
  fonts are inherited. No theme-specific code.
- Plugin CSS is structural and low-specificity (`:where()`, `sde-` prefixed
  classes, no `!important`), enqueued only where plugin output is rendered.
- Public parts are dynamic server-rendered blocks only; no shortcodes
  (amended 2026-12-10, product owner).
- Templates are overridable from the (child) theme under
  `skaut-dance-events/`; markup-level filters supplement them.
- Seat/state colours are custom properties; states also differ by shape, icon
  or text (requirement 13).
- Fully custom frontends use the REST API; the server remains authoritative
  (ADR-0003).

## Alternatives
Own fixed design (consistent but foreign on most sites); a colour settings
screen (more UI, duplicates the theme); per-theme compatibility CSS for DSW and
the ball site (brittle, not generic); shortcodes only or as equivalents of the
blocks (worse editor experience, a second API to keep in sync; rejected by the
product owner); client-only rendering (worse accessibility, SEO
and server authority).

## Consequences
Appearance depends on the theme's presets; sites without presets get the
neutral fallback. Template overrides become a public contract: template names
and passed variables must be versioned and documented. Visual checks on the
reference themes are part of the frontend phases.

## Related Requirements
13, 15

## Related Phases
10, 11, 13, 14, 27, 28

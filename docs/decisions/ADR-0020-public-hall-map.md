# ADR-0020 — Public Hall Map

## Status
Accepted

## Context
Phase 10 shows an event's hall to the public (requirements 04, 13, 15). The
event lifecycle (ADR-0014) has non-public statuses, ticket types can be hidden
or inactive (ADR-0019), and the product owner decided on 2026-12-10: display
only (selection comes in phase 13), the event is chosen explicitly in the block,
the map is public from Sales Open, and the plugin has blocks only, no
shortcodes (ADR-0015 amended).

## Decision
- **Embedding**: one dynamic block, `skaut-dance-events/hall-map`
  (`blocks/hall-map/block.json`, server render), attribute `event` (integer).
  The editor lists events (except archived) to people who can edit posts and
  previews the real output with `ServerSideRender`. Front-end assets are
  declared in `block.json`, so WordPress loads them only where the block
  renders. No shortcode.
- **Visibility**: `Application\Frontend\Public_Hall_Map` returns nothing for
  unknown, Draft, Preparing and Archived events; the block then shows only
  "This event is not available." Sales Open and Sales Paused show the map,
  Closed shows it as ended. The sales message (`Sales_State`) is open, not
  started (event sales start in the future), paused or ended.
- **Seat states**: a seat is *available* when its ticket type is public,
  active and on sale now (`Ticket_Type::is_on_sale`), otherwise *not
  available*. Hidden and inactive types are never shown, neither in seat
  titles nor in the summary. Reserved and sold states are added by phases 12
  and 15; standing availability is the capacity until orders exist.
- **Rendering**: `Frontend\Hall_Map_Svg` draws the layout with classes and
  `data-state`/`data-seat`; available seats are filled, unavailable ones dashed
  and crossed out, so colour is never the only signal. The SVG is `role="img"`
  with a summary; the accessible alternative is the summary table (type,
  price, whole-table price, available count).
- **Templates** (public contract): `templates/hall-map.php` and
  `templates/unavailable.php`, overridable from
  `<child or parent theme>/skaut-dance-events/<name>.php`
  (`Frontend\Templates`, `locate_template`). Variables are passed in `$args`
  and documented in each template header; markup values arrive escaped
  (`wrapper`, `map`), everything else is escaped in the template.
  Filter `skaut_dance_events_hall_map_labels` changes the state labels.
- **Styles**: `blocks/hall-map/style.css`, `:where()` selectors, `sde-` BEM
  classes, `--sde-*` custom properties chained to `--wp--preset--color--base`,
  `contrast`, `accent`/`accent-1`/`primary` and `--wp--preset--spacing--30`,
  with neutral fallbacks; an own focus outline.
- **Pan and zoom**: a small script changes the SVG `viewBox` (buttons, drag,
  pinch; pure math in `assets/src/hall-map/zoom.ts`). Without it the map
  scales to its container. Vertical page scrolling stays possible until the
  map is zoomed in.
- **Queries**: event, types, hall and seats — four queries per block, nothing
  cached (live availability later, requirement 13).

## Alternatives
- Shortcode equivalents: rejected by the product owner.
- An automatic "current event": convenient, but needs rules for several open
  events; can be added later as another attribute value.
- Showing the map from Preparing: lets editors prepare the page, but shows
  unfinished prices to the public. The editor preview shows the "not available"
  message instead.
- Client-side rendering from the REST API: worse without JavaScript, needs
  phase 11 first.
- Reusing the admin `Hall_Layout_Preview`: it has fixed colours and no seat
  states; the public drawing is separate and themable.

## Consequences
- Phase 13 adds selection on top of the same SVG (`data-seat`) and template.
- Editors (not only event managers) see the names of non-archived events,
  including drafts, in the block select.
- Theme overrides of `hall-map.php` must be updated when later phases add
  variables; such changes are listed in the changelog.

## Related Requirements
04, 13, 15

## Related Phases
10, 11, 12, 13, 15

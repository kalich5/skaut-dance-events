# Architecture

## Entry point
`skaut-dance-events.php` registers a small PSR-4 autoloader (the plugin has no
runtime Composer dependencies), builds the object graph and calls
`Plugin::register()`. `Plugin` only wires callbacks to WordPress hooks; it holds
no business logic.

WordPress hook registration goes through the `Hooks` interface
(`Infrastructure\WordPress\WordPress_Hooks` in production, a fake in unit tests),
so wiring is testable without WordPress.

## Namespaces and layers
Root namespace `SkautDance\Events\` → `src/`. File names follow PSR-4
(`src/Lifecycle/Activator.php`), class names use WordPress style
(`Site_Provisioner`).

| Namespace | Responsibility | May depend on |
|---|---|---|
| `Domain` | Entities, value objects, domain rules (money, states, symbols). | nothing |
| `Application` | Use cases, transactions, repository and service interfaces. | `Domain` |
| `Infrastructure` | Persistence (`$wpdb`, `{$wpdb->prefix}sd_*` tables), WordPress integration, email, QR, CSV. | `Application`, `Domain` |
| `Admin` | Admin screens. | `Application`, `Domain` |
| `Rest` | REST controllers and permission callbacks. | `Application`, `Domain` |
| `Public` | Public pages, hall map, checkout UI. | `Application`, `Domain` |
| `Lifecycle` | Activation, deactivation, site provisioning (ADR-0008). | `Application`, `Infrastructure` |

Directories are created when the first class needs them. WordPress functions
are used only outside `Domain` and `Application`.

## Multisite
Every site has its own tables and data (ADR-0001). `Lifecycle\Activator`
provisions the current site, every site on network activation, and each new site
on `wp_initialize_site` when the plugin is network-active (ADR-0008). The
provisioner is a no-op until phase 02 adds the schema.

<?php
/**
 * Plugin Name:       Skaut Dance Events
 * Plugin URI:        https://github.com/kalich5/skaut-dance-events
 * Description:       Event, seating, ticketing and bank-transfer payment management for scout dance events.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       skaut-dance-events
 * Domain Path:       /languages
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

use SkautDance\Events\Infrastructure\WordPress\WordPress_Hooks;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Noop_Site_Provisioner;
use SkautDance\Events\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SKAUT_DANCE_EVENTS_FILE', __FILE__ );

// The plugin has no runtime Composer dependencies, so it ships its own PSR-4 autoloader.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'SkautDance\\Events\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';

		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

( new Plugin(
	__FILE__,
	new WordPress_Hooks(),
	new Activator( new Noop_Site_Provisioner(), plugin_basename( __FILE__ ) ),
	new Deactivator()
) )->register();

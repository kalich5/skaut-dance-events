<?php
/**
 * Contains the Plugin class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events;

use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;

/**
 * The single entry point of the plugin: wires everything to WordPress hooks.
 */
final class Plugin {

	public const VERSION = '0.1.0';

	public const TEXT_DOMAIN = 'skaut-dance-events';

	/**
	 * Constructs the plugin.
	 *
	 * @param string      $file        The absolute path of the main plugin file.
	 * @param Hooks       $hooks       The hook registrar.
	 * @param Activator   $activator   Handles activation and site provisioning.
	 * @param Deactivator $deactivator Handles deactivation.
	 */
	public function __construct(
		private readonly string $file,
		private readonly Hooks $hooks,
		private readonly Activator $activator,
		private readonly Deactivator $deactivator
	) {}

	/**
	 * Registers all hooks of the plugin.
	 */
	public function register(): void {
		$this->hooks->on_activation( $this->file, array( $this->activator, 'activate' ) );
		$this->hooks->on_deactivation( $this->file, array( $this->deactivator, 'deactivate' ) );
		// Priority 200: after WordPress core has finished initializing the new site.
		$this->hooks->add_action( 'wp_initialize_site', array( $this->activator, 'provision_new_site' ), 200 );
		$this->hooks->add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	/**
	 * Loads the translations bundled with the plugin.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( $this->file ) ) . '/languages' );
	}
}

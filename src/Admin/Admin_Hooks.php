<?php
/**
 * Contains the Admin_Hooks class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Hooks;

/**
 * Wires the admin menu, settings and notices to WordPress.
 */
final class Admin_Hooks {

	/**
	 * Constructs the wiring.
	 *
	 * @param Menu                   $menu     The admin menu.
	 * @param Settings_Screen        $settings The settings screen.
	 * @param Migration_Error_Notice $notice   The migration error notice.
	 */
	public function __construct(
		private readonly Menu $menu,
		private readonly Settings_Screen $settings,
		private readonly Migration_Error_Notice $notice
	) {}

	/**
	 * Registers the admin hooks.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'admin_menu', array( $this->menu, 'register' ) );
		$hooks->add_action( 'admin_init', array( $this->settings, 'register_settings' ) );
		$hooks->add_filter( 'option_page_capability_' . Settings_Screen::OPTION_GROUP, array( $this->settings, 'option_page_capability' ) );
		$hooks->add_action( 'admin_notices', array( $this->notice, 'render' ) );
	}
}

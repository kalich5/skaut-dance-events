<?php
/**
 * Contains the Menu class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

/**
 * Registers the plugin's admin menu with the screens the current user may open.
 */
final class Menu {

	/**
	 * The screens in menu order.
	 *
	 * @var list<Screen>
	 */
	private readonly array $screens;

	/**
	 * Constructs the menu.
	 *
	 * @param Screen ...$screens The screens in menu order.
	 */
	public function __construct( Screen ...$screens ) {
		$this->screens = array_values( $screens );
	}

	/**
	 * Registers the menu (`admin_menu`). The top-level entry opens the first screen the user may access.
	 */
	public function register(): void {
		$accessible = array_values(
			array_filter(
				$this->screens,
				static fn ( Screen $screen ): bool => current_user_can( $screen->capability()->value )
			)
		);

		if ( array() === $accessible ) {
			return;
		}

		$parent = $accessible[0];

		add_menu_page(
			__( 'Dance Events', 'skaut-dance-events' ),
			__( 'Dance Events', 'skaut-dance-events' ),
			$parent->capability()->value,
			$parent->slug(),
			array( $parent, 'render' ),
			'dashicons-tickets-alt',
			30
		);

		foreach ( $accessible as $screen ) {
			add_submenu_page(
				$parent->slug(),
				$screen->title(),
				$screen->title(),
				$screen->capability()->value,
				$screen->slug(),
				array( $screen, 'render' )
			);
		}
	}
}

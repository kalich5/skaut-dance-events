<?php
/**
 * Contains the WordPress_Hooks class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Hooks;

/**
 * Registers callbacks with the WordPress plugin API.
 */
final class WordPress_Hooks implements Hooks {

	/**
	 * Adds a callback to an action.
	 *
	 * @param string   $hook          The action name.
	 * @param callable $callback      The callback.
	 * @param int      $priority      The priority.
	 * @param int      $accepted_args The number of arguments the callback accepts.
	 */
	public function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		add_action( $hook, $callback, $priority, $accepted_args );
	}

	/**
	 * Adds a callback to a filter.
	 *
	 * @param string   $hook          The filter name.
	 * @param callable $callback      The callback.
	 * @param int      $priority      The priority.
	 * @param int      $accepted_args The number of arguments the callback accepts.
	 */
	public function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		add_filter( $hook, $callback, $priority, $accepted_args );
	}

	/**
	 * Registers the plugin activation callback.
	 *
	 * @param string   $file     The main plugin file.
	 * @param callable $callback The callback.
	 */
	public function on_activation( string $file, callable $callback ): void {
		register_activation_hook( $file, $callback );
	}

	/**
	 * Registers the plugin deactivation callback.
	 *
	 * @param string   $file     The main plugin file.
	 * @param callable $callback The callback.
	 */
	public function on_deactivation( string $file, callable $callback ): void {
		register_deactivation_hook( $file, $callback );
	}
}

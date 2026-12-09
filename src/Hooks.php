<?php
/**
 * Contains the Hooks interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events;

/**
 * Registers callbacks with WordPress, so that the wiring can be tested without WordPress.
 */
interface Hooks {

	/**
	 * Adds a callback to an action.
	 *
	 * @param string   $hook          The action name.
	 * @param callable $callback      The callback.
	 * @param int      $priority      The priority.
	 * @param int      $accepted_args The number of arguments the callback accepts.
	 */
	public function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void;

	/**
	 * Adds a callback to a filter.
	 *
	 * @param string   $hook          The filter name.
	 * @param callable $callback      The callback.
	 * @param int      $priority      The priority.
	 * @param int      $accepted_args The number of arguments the callback accepts.
	 */
	public function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void;

	/**
	 * Registers the plugin activation callback.
	 *
	 * @param string   $file     The main plugin file.
	 * @param callable $callback The callback.
	 */
	public function on_activation( string $file, callable $callback ): void;

	/**
	 * Registers the plugin deactivation callback.
	 *
	 * @param string   $file     The main plugin file.
	 * @param callable $callback The callback.
	 */
	public function on_deactivation( string $file, callable $callback ): void;
}

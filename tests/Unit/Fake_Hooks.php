<?php
/**
 * Contains the Fake_Hooks class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use SkautDance\Events\Hooks;

/**
 * Records hook registrations instead of calling WordPress.
 */
final class Fake_Hooks implements Hooks {

	/**
	 * Registered actions by hook name.
	 *
	 * @var array<string, list<array{callback: callable, priority: int, accepted_args: int}>>
	 */
	public array $actions = array();

	/**
	 * Registered activation callbacks.
	 *
	 * @var list<array{file: string, callback: callable}>
	 */
	public array $activation = array();

	/**
	 * Registered deactivation callbacks.
	 *
	 * @var list<array{file: string, callback: callable}>
	 */
	public array $deactivation = array();

	/**
	 * Records an action.
	 *
	 * @param string   $hook          The action name.
	 * @param callable $callback      The callback.
	 * @param int      $priority      The priority.
	 * @param int      $accepted_args The number of arguments the callback accepts.
	 */
	public function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$this->actions[ $hook ][] = array(
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
	}

	/**
	 * Records a filter; filters and actions share one list, as in WordPress.
	 *
	 * @param string   $hook          The filter name.
	 * @param callable $callback      The callback.
	 * @param int      $priority      The priority.
	 * @param int      $accepted_args The number of arguments the callback accepts.
	 */
	public function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$this->add_action( $hook, $callback, $priority, $accepted_args );
	}

	/**
	 * Records the activation callback.
	 *
	 * @param string   $file     The main plugin file.
	 * @param callable $callback The callback.
	 */
	public function on_activation( string $file, callable $callback ): void {
		$this->activation[] = array(
			'file'     => $file,
			'callback' => $callback,
		);
	}

	/**
	 * Records the deactivation callback.
	 *
	 * @param string   $file     The main plugin file.
	 * @param callable $callback The callback.
	 */
	public function on_deactivation( string $file, callable $callback ): void {
		$this->deactivation[] = array(
			'file'     => $file,
			'callback' => $callback,
		);
	}
}

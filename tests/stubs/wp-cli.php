<?php
/**
 * The part of WP-CLI the plugin uses, for static analysis only (phpstan.neon `scanFiles`); never loaded.
 *
 * @package skaut-dance-events
 */

// phpcs:ignoreFile -- A stub of a third-party class.

/**
 * WP-CLI.
 */
class WP_CLI {

	/**
	 * Registers a command.
	 *
	 * @param string $name    The command.
	 * @param object $command The handler.
	 */
	public static function add_command( string $name, object $command ): void {}

	/**
	 * Prints a success message.
	 *
	 * @param string $message The message.
	 */
	public static function success( string $message ): void {}

	/**
	 * Prints a warning.
	 *
	 * @param string $message The message.
	 */
	public static function warning( string $message ): void {}

	/**
	 * Prints an error and exits.
	 *
	 * @param string $message The message.
	 */
	public static function error( string $message ): never {
		exit( 1 );
	}
}

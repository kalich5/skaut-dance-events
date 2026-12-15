<?php
/**
 * Contains the Hall_Editor_Assets class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;

/**
 * Loads the built hall editor (`build/hall-editor.*`) on the Edit Hall screen only.
 */
final class Hall_Editor_Assets {

	public const HANDLE = 'skaut-dance-events-hall-editor';

	/**
	 * Constructs the loader.
	 *
	 * @param string $plugin_file The absolute path of the main plugin file.
	 */
	public function __construct( private readonly string $plugin_file ) {}

	/**
	 * Enqueues the editor (`admin_enqueue_scripts`). Without a build the static preview stays.
	 *
	 * @param string $hook_suffix The admin page hook.
	 */
	public function enqueue( string $hook_suffix ): void {
		$asset_file = dirname( $this->plugin_file ) . '/build/hall-editor.asset.php';

		if (
			! str_ends_with( $hook_suffix, '_page_' . Halls_Screen::SLUG )
			|| ! $this->is_edit_view()
			|| ! current_user_can( Capability::Manage_Halls->value )
			|| ! is_readable( $asset_file )
		) {
			return;
		}

		$asset        = require $asset_file;
		$dependencies = is_array( $asset ) && is_array( $asset['dependencies'] ?? null ) ? array_values( array_filter( $asset['dependencies'], static fn( mixed $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) ) : array();
		$version      = is_array( $asset ) && is_string( $asset['version'] ?? null ) ? $asset['version'] : null;

		wp_enqueue_script( self::HANDLE, plugins_url( 'build/hall-editor.js', $this->plugin_file ), $dependencies, $version, array( 'in_footer' => true ) );
		wp_set_script_translations( self::HANDLE, 'skaut-dance-events', dirname( $this->plugin_file ) . '/languages' );

		if ( is_readable( dirname( $this->plugin_file ) . '/build/hall-editor.css' ) ) {
			wp_enqueue_style( self::HANDLE, plugins_url( 'build/hall-editor.css', $this->plugin_file ), array( 'wp-components' ), $version );
		}
	}

	/**
	 * Whether the Halls screen shows a template for editing.
	 */
	private function is_edit_view(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state.
		return isset( $_GET['action'] ) && 'edit' === $_GET['action'];
	}
}

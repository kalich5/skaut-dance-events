<?php
/**
 * Contains the Deactivator class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

/**
 * Handles plugin deactivation.
 */
final class Deactivator {

	/**
	 * Deactivates the plugin. Nothing to clean up yet; scheduled events arrive in phase 12.
	 */
	public function deactivate(): void {}
}

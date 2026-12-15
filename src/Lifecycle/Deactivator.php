<?php
/**
 * Contains the Deactivator class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Order_Expiry;
use SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup;

/**
 * Handles plugin deactivation.
 */
final class Deactivator {

	/**
	 * Deactivates the plugin on the current site: removes the reservation cleanup, order expiry and email jobs. Other sites of a network keep
	 * theirs until uninstall; the job does nothing while the plugin is inactive.
	 */
	public function deactivate(): void {
		Reservation_Cleanup::unschedule();
		Order_Expiry::unschedule();
		Email_Sender::unschedule();
	}
}

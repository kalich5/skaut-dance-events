<?php
/**
 * Contains the Migration_Error_Notice class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Infrastructure\Database\Migrator;

/**
 * Tells settings managers that a database update failed; details stay in the server log.
 */
final class Migration_Error_Notice {

	/**
	 * Renders the notice (`admin_notices`).
	 */
	public function render(): void {
		if ( ! current_user_can( Capability::Manage_Settings->value ) ) {
			return;
		}

		$error = get_option( Migrator::ERROR_OPTION );

		if ( ! is_array( $error ) || ! isset( $error['version'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: database schema version */
					__( 'Skaut Dance Events: the database update to version %d failed. It is retried automatically; details are in the server log.', 'skaut-dance-events' ),
					(int) $error['version']
				)
			)
		);
	}
}

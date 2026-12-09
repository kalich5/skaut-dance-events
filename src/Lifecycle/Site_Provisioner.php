<?php
/**
 * Contains the Site_Provisioner interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

/**
 * Prepares the current site for the plugin (database tables arrive in phase 02).
 */
interface Site_Provisioner {

	/**
	 * Provisions the current site. Must be idempotent.
	 */
	public function provision(): void;
}

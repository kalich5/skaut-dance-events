<?php
/**
 * Contains the Noop_Site_Provisioner class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

/**
 * Provisions nothing; replaced by the schema provisioner in phase 02.
 */
final class Noop_Site_Provisioner implements Site_Provisioner {

	/**
	 * Provisions the current site.
	 */
	public function provision(): void {}
}

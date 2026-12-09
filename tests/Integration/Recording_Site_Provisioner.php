<?php
/**
 * Contains the Recording_Site_Provisioner class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Lifecycle\Site_Provisioner;

/**
 * Records on which sites provisioning ran.
 */
final class Recording_Site_Provisioner implements Site_Provisioner {

	/**
	 * The IDs of the provisioned sites, in order.
	 *
	 * @var list<int>
	 */
	public array $site_ids = array();

	/**
	 * Records the current site.
	 */
	public function provision(): void {
		$this->site_ids[] = get_current_blog_id();
	}
}

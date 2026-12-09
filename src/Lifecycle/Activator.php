<?php
/**
 * Contains the Activator class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Lifecycle;

use WP_Site;

/**
 * Provisions sites on activation and when a new site of a network is initialized (ADR-0008).
 */
final class Activator {

	/**
	 * Constructs the activator.
	 *
	 * @param Site_Provisioner $provisioner     Provisions one site.
	 * @param string           $plugin_basename The plugin basename, e.g. `skaut-dance-events/skaut-dance-events.php`.
	 */
	public function __construct(
		private readonly Site_Provisioner $provisioner,
		private readonly string $plugin_basename
	) {}

	/**
	 * Activates the plugin on the current site, or on every site when network-activated.
	 *
	 * @param bool $network_wide Whether the plugin is being activated for the whole network.
	 */
	public function activate( bool $network_wide = false ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			$this->provisioner->provision();

			return;
		}

		// shortcut: provisions all sites in one request; phase 02 adds lazy per-site migration for large networks.
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			$this->provision_site( (int) $site_id );
		}
	}

	/**
	 * Provisions a newly created site of a network where the plugin is network-active.
	 *
	 * @param WP_Site $site The new site.
	 */
	public function provision_new_site( WP_Site $site ): void {
		$network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );

		if ( ! isset( $network_plugins[ $this->plugin_basename ] ) ) {
			return;
		}

		$this->provision_site( (int) $site->blog_id );
	}

	/**
	 * Provisions one site of the network.
	 *
	 * @param int $site_id The site ID.
	 */
	private function provision_site( int $site_id ): void {
		switch_to_blog( $site_id );

		try {
			$this->provisioner->provision();
		} finally {
			restore_current_blog();
		}
	}
}

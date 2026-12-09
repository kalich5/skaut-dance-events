<?php
/**
 * Contains the Multisite_Provisioning_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Lifecycle\Activator;
use WP_UnitTestCase;

/**
 * Tests site provisioning on a multisite network (ADR-0008).
 *
 * @covers \SkautDance\Events\Lifecycle\Activator
 */
final class Multisite_Provisioning_Test extends WP_UnitTestCase {

	private const BASENAME = 'skaut-dance-events/skaut-dance-events.php';

	/**
	 * Records the provisioned sites.
	 *
	 * @var Recording_Site_Provisioner
	 */
	private Recording_Site_Provisioner $provisioner;

	/**
	 * The activator under test.
	 *
	 * @var Activator
	 */
	private Activator $activator;

	/**
	 * Skips the tests outside a multisite network.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}

		$this->provisioner = new Recording_Site_Provisioner();
		$this->activator   = new Activator( $this->provisioner, self::BASENAME );
	}

	/**
	 * Tests that network activation provisions every site and returns to the current one.
	 */
	public function test_network_activation_provisions_every_site(): void {
		self::factory()->blog->create_many( 2 );
		$current = get_current_blog_id();

		$this->activator->activate( true );

		$all_sites = array_map(
			'intval',
			get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			)
		);
		$this->assertGreaterThanOrEqual( 3, count( $all_sites ) );
		$this->assertEqualsCanonicalizing( $all_sites, $this->provisioner->site_ids );
		$this->assertSame( $current, get_current_blog_id() );
	}

	/**
	 * Tests that activating on one site of a network provisions only that site.
	 */
	public function test_site_activation_provisions_only_current_site(): void {
		self::factory()->blog->create();

		$this->activator->activate( false );

		$this->assertSame( array( get_current_blog_id() ), $this->provisioner->site_ids );
	}

	/**
	 * Tests that a new site is provisioned, alone, when the plugin is network-active.
	 */
	public function test_new_site_is_provisioned_when_network_active(): void {
		update_site_option( 'active_sitewide_plugins', array( self::BASENAME => time() ) );
		add_action( 'wp_initialize_site', array( $this->activator, 'provision_new_site' ), 200 );

		$site_id = self::factory()->blog->create();

		$this->assertSame( array( $site_id ), $this->provisioner->site_ids );
	}

	/**
	 * Tests that a new site is not provisioned when the plugin is not network-active.
	 */
	public function test_new_site_is_not_provisioned_when_not_network_active(): void {
		update_site_option( 'active_sitewide_plugins', array() );
		add_action( 'wp_initialize_site', array( $this->activator, 'provision_new_site' ), 200 );

		self::factory()->blog->create();

		$this->assertSame( array(), $this->provisioner->site_ids );
	}
}

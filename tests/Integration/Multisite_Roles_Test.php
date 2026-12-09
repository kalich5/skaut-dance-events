<?php
/**
 * Contains the Multisite_Roles_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Role_Installer;
use WP_UnitTestCase;

/**
 * Tests that roles are installed per site on a network (ADR-0008, ADR-0013).
 *
 * @covers \SkautDance\Events\Lifecycle\Role_Installer
 * @covers \SkautDance\Events\Lifecycle\Activator
 */
final class Multisite_Roles_Test extends WP_UnitTestCase {

	private const BASENAME = 'skaut-dance-events/skaut-dance-events.php';

	/**
	 * Skips the tests outside a multisite network.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}
	}

	/**
	 * Tests that network activation installs the roles on every site.
	 */
	public function test_network_activation_installs_roles_everywhere(): void {
		$site_ids = self::factory()->blog->create_many( 2 );

		( new Activator( new Role_Installer(), self::BASENAME ) )->activate( true );

		foreach ( array_merge( array( get_current_blog_id() ), $site_ids ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$this->assertNotNull( get_role( 'sd_event_manager' ), "Site $site_id has the roles." );
			$this->assertTrue( get_role( 'administrator' )?->has_cap( Capability::Manage_Settings->value ) );
			( new Role_Installer() )->uninstall();
			restore_current_blog();
		}
	}

	/**
	 * Tests that roles of one site never change another site.
	 */
	public function test_roles_are_per_site(): void {
		$other = self::factory()->blog->create();

		( new Role_Installer() )->provision();

		switch_to_blog( $other );
		$this->assertNull( get_role( 'sd_event_manager' ), 'The other site has no roles yet.' );
		restore_current_blog();

		$this->assertNotNull( get_role( 'sd_event_manager' ) );
		( new Role_Installer() )->uninstall();
	}

	/**
	 * Tests that a new site of a network where the plugin is network-active gets the roles.
	 */
	public function test_new_site_gets_roles(): void {
		update_site_option( 'active_sitewide_plugins', array( self::BASENAME => time() ) );
		add_action( 'wp_initialize_site', array( new Activator( new Role_Installer(), self::BASENAME ), 'provision_new_site' ), 200 );

		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertNotNull( get_role( 'sd_viewer' ) );
		restore_current_blog();
	}
}

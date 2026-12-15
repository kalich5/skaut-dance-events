<?php
/**
 * Contains the Role_Installer_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Roles;
use SkautDance\Events\Lifecycle\Role_Installer;
use WP_UnitTestCase;

/**
 * Tests installing and removing the plugin roles on a site (ADR-0013).
 *
 * @covers \SkautDance\Events\Lifecycle\Role_Installer
 */
final class Role_Installer_Test extends WP_UnitTestCase {

	/**
	 * Removes the roles again: the test rollback restores the roles option, but not the in-memory role objects.
	 */
	public function tear_down(): void {
		( new Role_Installer() )->uninstall();

		parent::tear_down();
	}

	/**
	 * Tests that every role gets exactly its capabilities, and re-running changes nothing.
	 */
	public function test_installs_the_matrix(): void {
		$installer = new Role_Installer();
		$installer->provision();
		$installer->provision();

		foreach ( Roles::matrix() as $slug => $capabilities ) {
			$role = get_role( $slug );
			$this->assertNotNull( $role, $slug );

			foreach ( Capability::cases() as $capability ) {
				$this->assertSame( in_array( $capability, $capabilities, true ), $role->has_cap( $capability->value ), "$slug / {$capability->value}" );
			}
		}

		$this->assertTrue( (bool) get_role( 'sd_viewer' )?->has_cap( 'read' ) );
		$this->assertFalse( (bool) get_role( 'editor' )?->has_cap( Capability::Manage_Events->value ) );
		$this->assertSame( Roles::VERSION, (int) get_option( Role_Installer::VERSION_OPTION ) );
	}

	/**
	 * Tests that a capability not in the matrix is revoked from a plugin role.
	 */
	public function test_revokes_capabilities_outside_the_matrix(): void {
		$installer = new Role_Installer();
		$installer->provision();
		get_role( 'sd_viewer' )?->add_cap( Capability::Manage_Payments->value );

		$installer->provision();

		$this->assertFalse( (bool) get_role( 'sd_viewer' )?->has_cap( Capability::Manage_Payments->value ) );
	}

	/**
	 * Tests that the lazy check installs roles on an outdated site and does nothing on a current one.
	 */
	public function test_lazy_check(): void {
		$installer = new Role_Installer();
		$installer->uninstall();

		$installer->maybe_provision();
		$this->assertNotNull( get_role( 'sd_event_manager' ), 'An outdated site is updated.' );

		remove_role( 'sd_event_manager' );
		$installer->maybe_provision();
		$this->assertNull( get_role( 'sd_event_manager' ), 'A current site is not touched.' );
	}

	/**
	 * Tests that a user of a plugin role has exactly the role's capabilities.
	 */
	public function test_user_capabilities(): void {
		( new Role_Installer() )->provision();
		$user = self::factory()->user->create_and_get( array( 'role' => 'sd_checkin_manager' ) );

		$this->assertTrue( user_can( $user, Capability::Manage_Checkin->value ) );
		$this->assertFalse( user_can( $user, Capability::Manage_Orders->value ) );
		$this->assertFalse( user_can( $user, 'edit_posts' ) );
	}

	/**
	 * Tests that uninstall removes the roles and every plugin capability.
	 */
	public function test_uninstall(): void {
		$installer = new Role_Installer();
		$installer->provision();
		get_role( 'editor' )?->add_cap( Capability::View_Reports->value );

		$installer->uninstall();

		foreach ( array_keys( Roles::PLUGIN_ROLES ) as $slug ) {
			$this->assertNull( get_role( $slug ), $slug );
		}

		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( Capability::cases() as $capability ) {
				$this->assertFalse( $role->has_cap( $capability->value ), "{$role->name} / {$capability->value}" );
			}
		}

		$this->assertFalse( get_option( Role_Installer::VERSION_OPTION ) );
	}
}

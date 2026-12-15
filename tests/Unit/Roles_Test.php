<?php
/**
 * Contains the Roles_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Roles;

/**
 * Tests the role → capability matrix against requirement 12.
 *
 * @covers \SkautDance\Events\Application\Roles
 */
final class Roles_Test extends TestCase {

	/**
	 * The matrix of requirement 12, row by row: capability => granted roles.
	 */
	private const REQUIREMENT_12 = array(
		'sd_manage_events'       => array( 'administrator', 'sd_event_manager' ),
		'sd_manage_halls'        => array( 'administrator', 'sd_event_manager' ),
		'sd_manage_ticket_types' => array( 'administrator', 'sd_event_manager' ),
		'sd_manage_orders'       => array( 'administrator', 'sd_event_manager', 'sd_payment_manager' ),
		'sd_manage_payments'     => array( 'administrator', 'sd_event_manager', 'sd_payment_manager' ),
		'sd_manage_checkin'      => array( 'administrator', 'sd_event_manager', 'sd_checkin_manager' ),
		'sd_view_reports'        => array( 'administrator', 'sd_event_manager', 'sd_payment_manager', 'sd_viewer' ),
		'sd_export_data'         => array( 'administrator', 'sd_event_manager', 'sd_payment_manager' ),
		'sd_manage_settings'     => array( 'administrator' ),
	);

	/**
	 * Tests every cell of the matrix.
	 */
	public function test_matrix_matches_requirement_12(): void {
		$matrix = Roles::matrix();

		$this->assertSame( array( 'administrator', 'sd_event_manager', 'sd_payment_manager', 'sd_checkin_manager', 'sd_viewer' ), array_keys( $matrix ) );
		$this->assertSame( array_keys( self::REQUIREMENT_12 ), array_map( static fn ( Capability $capability ): string => $capability->value, Capability::cases() ) );

		foreach ( Capability::cases() as $capability ) {
			foreach ( $matrix as $role => $capabilities ) {
				$this->assertSame(
					in_array( $role, self::REQUIREMENT_12[ $capability->value ], true ),
					in_array( $capability, $capabilities, true ),
					"$role / {$capability->value}"
				);
			}
		}
	}

	/**
	 * Tests that every plugin role has a display name and the administrator is not a plugin role.
	 */
	public function test_plugin_roles(): void {
		$this->assertSame( array_slice( array_keys( Roles::matrix() ), 1 ), array_keys( Roles::PLUGIN_ROLES ) );
		$this->assertArrayNotHasKey( Roles::ADMINISTRATOR, Roles::PLUGIN_ROLES );
	}
}

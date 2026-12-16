<?php
/**
 * Contains the Multisite_Orders_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Admin\Privacy_Tools;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;

/**
 * Tests that orders, their personal data tools and check-in stay on their site: an order ID or a buyer's email of
 * another site reaches nothing (ADR-0001, ADR-0035, ADR-0039).
 *
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store
 * @covers \SkautDance\Events\Admin\Privacy_Tools
 */
final class Multisite_Orders_Test extends Database_Test_Case {

	/**
	 * An order and item ID no other test uses.
	 */
	private const ID = 900001;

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
	 * Tests that the main site cannot read, export, erase, anonymize or check in an order of another site.
	 */
	public function test_orders_are_isolated_per_site(): void {
		global $wpdb;

		$site_id = $this->migrated_site();
		$now     = new DateTimeImmutable( '2026-12-16 10:00:00 UTC' );

		switch_to_blog( $site_id );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test fixture.
		$wpdb->insert(
			$wpdb->prefix . 'sd_orders',
			array(
				'id'              => self::ID,
				'event_id'        => 1,
				'variable_symbol' => '2026900001',
				'status'          => 'paid',
				'first_name'      => 'Other',
				'last_name'       => 'Buyer',
				'email'           => 'other-site@example.org',
				'phone'           => '+420 777 000 000',
				'total_amount'    => 35000,
				'currency'        => 'CZK',
				'due_at'          => '2026-12-19 10:00:00',
				'consented_at'    => '2026-12-16 10:00:00',
				'created_at'      => '2026-12-16 10:00:00',
			)
		);
		$wpdb->insert(
			$wpdb->prefix . 'sd_order_items',
			array(
				'id'             => self::ID,
				'order_id'       => self::ID,
				'event_id'       => 1,
				'ticket_type_id' => 1,
				'type_name'      => 'Standard',
				'seat_key'       => 't1:1',
				'unit_amount'    => 35000,
				'currency'       => 'CZK',
				'attendee_name'  => 'Other Guest',
			)
		);
		// phpcs:enable
		$this->assertNotNull( ( new Wpdb_Order_Query( $wpdb ) )->find( self::ID ), 'The order is on the other site.' );
		$this->assertCount( 1, ( new Privacy_Tools( new Wpdb_Order_Anonymizer( $wpdb, new Savepoint_Transaction() ), new Fixed_Clock( $now ) ) )->export( 'other-site@example.org' )['data'], 'Its own site exports it.' );
		$this->assertNotNull( ( new Wpdb_Checkin_Store( $wpdb ) )->ticket( self::ID ), 'Its own site finds the ticket.' );
		restore_current_blog();

		$anonymizer = new Wpdb_Order_Anonymizer( $wpdb, new Savepoint_Transaction() );
		$tools      = new Privacy_Tools( $anonymizer, new Fixed_Clock( $now ) );
		$this->assertNull( ( new Wpdb_Order_Query( $wpdb ) )->find( self::ID ) );
		$this->assertSame( array(), $tools->export( 'other-site@example.org' )['data'] );
		$this->assertFalse( $tools->erase( 'other-site@example.org' )['items_removed'] );
		$this->assertSame( Wpdb_Order_Anonymizer::NOT_FOUND, $anonymizer->anonymize( self::ID, 1, $now ) );
		$this->assertNull( ( new Wpdb_Checkin_Store( $wpdb ) )->ticket( self::ID ) );

		switch_to_blog( $site_id );
		$order = ( new Wpdb_Order_Query( $wpdb ) )->find( self::ID );
		$this->assertSame( 'other-site@example.org', $order['email'] ?? null, 'The other site keeps its buyer.' );
		$this->assertSame( array( 'Other Guest' ), ( new Wpdb_Order_Anonymizer( $wpdb, new Savepoint_Transaction() ) )->attendees( self::ID ) );
		restore_current_blog();
	}

	/**
	 * A new site with the shipped schema.
	 */
	private function migrated_site(): int {
		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertTrue( ( new Migrator( Migrations::shipped() ) )->migrate() );
		restore_current_blog();

		return $site_id;
	}
}

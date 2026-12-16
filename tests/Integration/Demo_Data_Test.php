<?php
/**
 * Contains the Demo_Data_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use WP_UnitTestCase;

/**
 * Tests the demo data: the scenario, no email, and removal of exactly the demo records (phase 36, ADR-0043).
 *
 * @covers \SkautDance\Events\Infrastructure\Demo\Demo_Data
 */
final class Demo_Data_Test extends WP_UnitTestCase {

	/**
	 * Tests the scenario and the refused second demo.
	 */
	public function test_create(): void {
		$demo  = $this->demo();
		$event = $demo->create( 1 )['event'];
		$ids   = (array) get_option( Demo_Data::OPTION );
		$batch = (int) ( $ids['batch'] ?? 0 );

		$this->assertSame(
			array(
				'cancelled'       => 1,
				'overdue'         => 1,
				'paid'            => 3,
				'pending_payment' => 3,
			),
			$this->statuses( $event )
		);
		$this->assertSame( 2, $this->rows( 'SELECT COUNT(*) FROM %i WHERE batch_id = %d AND status = %s', array( 'payments' ), $batch, 'matched' ), 'Two payments paid orders.' );
		$this->assertSame( 2, $this->rows( 'SELECT COUNT(*) FROM %i WHERE batch_id = %d AND review_reason IS NOT NULL', array( 'payments' ), $batch ), 'An unknown and a partial payment wait for review.' );
		$this->assertSame( 3, $this->rows( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', array( 'checkins' ), $event ) );
		$this->assertSame( 0, $this->rows( 'SELECT COUNT(*) FROM %i q JOIN %i o ON o.id = q.order_id WHERE o.event_id = %d AND q.status <> %s', array( 'email_queue', 'orders' ), $event, 'skipped' ), 'No email of a demo order is sent.' );

		$this->expectExceptionObject( new RuntimeException( 'This site already has demo data. Delete it first.' ) );
		$demo->create( 1 );
	}

	/**
	 * Tests that delete removes the demo records and nothing else.
	 */
	public function test_delete(): void {
		global $wpdb;

		$other = ( new Wpdb_Event_Repository( $wpdb ) )->insert( Event::create( Event_Test::data(), new DateTimeImmutable() ) );
		$demo  = $this->demo();
		$event = $demo->create( 1 )['event'];

		$this->assertTrue( $demo->delete() );
		$this->assertFalse( $demo->exists() );
		$this->assertFalse( $demo->delete(), 'Nothing left to delete.' );

		foreach ( array( 'orders', 'order_items', 'sold_seats', 'checkins', 'ticket_types', 'event_seats', 'event_halls', 'reservations' ) as $table ) {
			$this->assertSame( 0, $this->rows( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', array( $table ), $event ), $table );
		}

		$this->assertSame( 0, $this->rows( 'SELECT COUNT(*) FROM %i WHERE name LIKE %s', array( 'hall_templates' ), '[DEMO]%' ) );
		$this->assertSame( 0, $this->rows( 'SELECT COUNT(*) FROM %i WHERE file_name = %s', array( 'payment_batches' ), 'demo.csv' ) );
		$this->assertNull( ( new Wpdb_Event_Repository( $wpdb ) )->find( new Event_Id( $event ) ) );
		$this->assertNotNull( ( new Wpdb_Event_Repository( $wpdb ) )->find( $other ), 'Other events stay.' );
	}

	/**
	 * Tests that a demo on another site leaves this site alone.
	 */
	public function test_sites_are_isolated(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}

		$events  = ( new Wpdb_Event_Repository( $wpdb ) )->count( null );
		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertTrue( ( new Migrator( Migrations::shipped() ) )->migrate() );
		$this->demo()->create( 1 );
		restore_current_blog();

		$this->assertFalse( $this->demo()->exists() );
		$this->assertFalse( $this->demo()->delete() );
		$this->assertSame( $events, ( new Wpdb_Event_Repository( $wpdb ) )->count( null ) );

		switch_to_blog( $site_id );
		$this->assertTrue( $this->demo()->delete() );
		$this->assertSame( 0, ( new Wpdb_Event_Repository( $wpdb ) )->count( null ) );
		restore_current_blog();
	}

	/**
	 * The demo in the test transaction at a fixed time.
	 */
	private function demo(): Demo_Data {
		global $wpdb;

		return new Demo_Data( $wpdb, new Savepoint_Transaction(), new Fixed_Clock( new DateTimeImmutable( '2026-12-16 10:00:00 UTC' ) ) );
	}

	/**
	 * The orders of an event per status.
	 *
	 * @param int $event The event.
	 *
	 * @return array<string, int>
	 */
	private function statuses( int $event ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test check.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i WHERE event_id = %d GROUP BY status ORDER BY status', $wpdb->prefix . 'sd_orders', $event ), ARRAY_A );
		$result = array();

		foreach ( (array) $rows as $row ) {
			$result[ (string) $row['status'] ] = (int) $row['n'];
		}

		return $result;
	}

	/**
	 * A number from the database.
	 *
	 * @param literal-string $sql    The query; its `%i` are the tables, in order.
	 * @param list<string>   $tables The tables without prefixes.
	 * @param int|string     ...$args The other values.
	 */
	private function rows( string $sql, array $tables, int|string ...$args ): int {
		global $wpdb;

		$names = array_map( static fn ( string $table ): string => $wpdb->prefix . 'sd_' . $table, $tables );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Test check; prepared.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$names, ...$args ) ?? '' );
	}
}

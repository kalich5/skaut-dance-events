<?php
/**
 * Contains the Event_Repository_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use WP_UnitTestCase;

/**
 * Tests the events table and its repository. The plugin migrates the main site when it loads.
 *
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0001_Events
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository
 */
final class Event_Repository_Test extends WP_UnitTestCase {

	/**
	 * The repository.
	 *
	 * @var Wpdb_Event_Repository
	 */
	private Wpdb_Event_Repository $events;

	/**
	 * Sets up the repository.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		$this->events = new Wpdb_Event_Repository( $wpdb );
	}

	/**
	 * Tests that loading the plugin created the table with the planned columns.
	 */
	public function test_migration_created_the_table(): void {
		global $wpdb;

		$this->assertSame( Migrations::shipped()->latest_version(), (int) get_option( Migrator::VERSION_OPTION ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $wpdb->prefix . 'sd_events' ) );

		$this->assertSame(
			array( 'id', 'name', 'venue', 'notes', 'starts_at', 'ends_at', 'sales_start', 'sales_end', 'auto_cancel_unpaid', 'status', 'version', 'created_at', 'updated_at', 'max_tickets' ),
			$columns
		);
	}

	/**
	 * Tests that all fields survive a round trip and times are stored in UTC.
	 */
	public function test_round_trip(): void {
		global $wpdb;

		$prague = new DateTimeZone( 'Europe/Prague' );
		$data   = new Event_Data(
			'Ples Junáka',
			'Sokolovna',
			"Řádek 1\nŘádek 2",
			new DateTimeImmutable( '2027-03-01 19:00', $prague ),
			new DateTimeImmutable( '2027-03-02 02:00', $prague ),
			new DateTimeImmutable( '2027-01-15 08:00', $prague ),
			new DateTimeImmutable( '2027-02-28 23:59', $prague ),
			false
		);
		$now    = new DateTimeImmutable( '2027-01-01 10:00:00', $prague );

		$id    = $this->events->insert( Event::create( $data, $now ) );
		$event = $this->load( $id );

		$this->assertSame( $id->value(), $event->id?->value() );
		$this->assertSame( 'Ples Junáka', $event->data->name );
		$this->assertSame( 'Sokolovna', $event->data->venue );
		$this->assertSame( "Řádek 1\nŘádek 2", $event->data->notes );
		$this->assertSame( $data->starts_at->getTimestamp(), $event->data->starts_at->getTimestamp() );
		$this->assertSame( $data->ends_at->getTimestamp(), $event->data->ends_at->getTimestamp() );
		$this->assertSame( $data->sales_start?->getTimestamp(), $event->data->sales_start?->getTimestamp() );
		$this->assertSame( $data->sales_end?->getTimestamp(), $event->data->sales_end?->getTimestamp() );
		$this->assertFalse( $event->data->auto_cancel_unpaid );
		$this->assertSame( Event_Status::Draft, $event->status );
		$this->assertSame( 1, $event->version );
		$this->assertSame( $now->getTimestamp(), $event->created_at->getTimestamp() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Storage check.
		$stored = $wpdb->get_var( $wpdb->prepare( 'SELECT starts_at FROM %i WHERE id = %d', $wpdb->prefix . 'sd_events', $id->value() ) );
		$this->assertSame( '2027-03-01 18:00:00', $stored, 'Stored in UTC.' );
	}

	/**
	 * Tests that an event without a sales window stays without one.
	 */
	public function test_no_sales_window(): void {
		$event = $this->load( $this->insert( 'No window' ) );

		$this->assertNull( $event->data->sales_start );
		$this->assertNull( $event->data->sales_end );
		$this->assertTrue( $event->data->auto_cancel_unpaid );
	}

	/**
	 * Tests an unknown ID.
	 */
	public function test_find_unknown(): void {
		$this->assertNull( $this->events->find( new Event_Id( PHP_INT_MAX ) ) );
	}

	/**
	 * Tests listing newest start first, paging, the status filter and counts.
	 */
	public function test_list_and_count(): void {
		$this->insert( 'Old', '2026-01-01 19:00:00' );
		$this->insert( 'New', '2028-01-01 19:00:00' );
		$middle = $this->insert( 'Middle', '2027-01-01 19:00:00' );
		$this->move( $middle, Event_Status::Preparing );

		$this->assertSame( array( 'New', 'Middle', 'Old' ), $this->names( $this->events->list( null, 1, 10 ) ) );
		$this->assertSame( array( 'New', 'Middle' ), $this->names( $this->events->list( null, 1, 2 ) ) );
		$this->assertSame( array( 'Old' ), $this->names( $this->events->list( null, 2, 2 ) ) );
		$this->assertSame( array( 'Middle' ), $this->names( $this->events->list( Event_Status::Preparing, 1, 10 ) ) );
		$this->assertSame( 3, $this->events->count( null ) );
		$this->assertSame( 2, $this->events->count( Event_Status::Draft ) );
		$this->assertSame( 0, $this->events->count( Event_Status::Archived ) );
	}

	/**
	 * Tests that an update increments the version and a stale update is rejected.
	 */
	public function test_optimistic_locking(): void {
		$id     = $this->insert( 'Ball' );
		$loaded = $this->load( $id );

		$this->events->update( $loaded->with_status( Event_Status::Preparing, new DateTimeImmutable() ) );
		$this->assertSame( 2, $this->load( $id )->version );

		$this->expectException( Concurrent_Modification::class );
		$this->events->update( $loaded->with_status( Event_Status::Preparing, new DateTimeImmutable() ) );
	}

	/**
	 * Tests that the database refuses to delete an event past Preparing even with the right version.
	 */
	public function test_delete_is_guarded_in_sql(): void {
		$draft = $this->insert( 'Draft' );
		$this->events->delete( $this->load( $draft ) );
		$this->assertNull( $this->events->find( $draft ) );

		$selling = $this->insert( 'Selling' );
		$this->move( $selling, Event_Status::Preparing );
		$this->move( $selling, Event_Status::Sales_Open );
		$loaded = $this->load( $selling );

		try {
			// Bypass the domain check to prove the SQL guard.
			$this->events->delete( new Event( $loaded->id, $loaded->data, Event_Status::Draft, $loaded->version, $loaded->created_at, $loaded->updated_at ) );
			$this->fail( 'Expected an exception.' );
		} catch ( Concurrent_Modification ) {
			$this->assertNotNull( $this->events->find( $selling ) );
		}
	}

	/**
	 * Stores a Draft event.
	 *
	 * @param string $name      The name.
	 * @param string $starts_at The UTC start.
	 */
	private function insert( string $name, string $starts_at = '2027-03-01 19:00:00' ): Event_Id {
		$start = new DateTimeImmutable( $starts_at . ' UTC' );

		return $this->events->insert( Event::create( new Event_Data( $name, '', '', $start, $start->modify( '+6 hours' ), null, null, true ), new DateTimeImmutable() ) );
	}

	/**
	 * Loads a stored event.
	 *
	 * @param Event_Id $id The ID.
	 */
	private function load( Event_Id $id ): Event {
		$event = $this->events->find( $id );
		$this->assertNotNull( $event );

		return $event;
	}

	/**
	 * Moves a stored event to a status.
	 *
	 * @param Event_Id     $id     The ID.
	 * @param Event_Status $status The status.
	 */
	private function move( Event_Id $id, Event_Status $status ): void {
		$this->events->update( $this->load( $id )->with_status( $status, new DateTimeImmutable() ) );
	}

	/**
	 * The names of events.
	 *
	 * @param list<Event> $events The events.
	 *
	 * @return list<string>
	 */
	private function names( array $events ): array {
		return array_map( static fn ( Event $event ): string => $event->data->name, $events );
	}
}

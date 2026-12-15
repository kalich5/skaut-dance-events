<?php
/**
 * Contains the Multisite_Halls_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use WP_REST_Request;

/**
 * Tests that hall templates stay on their site (ADR-0001).
 *
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0002_Hall_Templates
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0003_Event_Halls
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0004_Ticket_Types
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository
 * @covers \SkautDance\Events\Frontend\Hall_Map_Block
 * @covers \SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository
 */
final class Multisite_Halls_Test extends Database_Test_Case {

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
	 * Tests that each site sees only its own templates, also by ID.
	 */
	public function test_templates_are_isolated_per_site(): void {
		global $wpdb;

		$main_count = ( new Wpdb_Hall_Template_Repository( $wpdb ) )->count();
		$site_id    = $this->migrated_site();

		switch_to_blog( $site_id );
		$repository = new Wpdb_Hall_Template_Repository( $wpdb );
		$id         = $repository->insert( Hall_Template::create( 'Other site hall', '', Hall_Layout::empty( 1000, 1000 ), new DateTimeImmutable() ) );
		$this->assertSame( 1, $repository->count() );
		restore_current_blog();

		$main = new Wpdb_Hall_Template_Repository( $wpdb );
		$this->assertSame( $main_count, $main->count() );
		$this->assertNotSame( 'Other site hall', $main->find( $id )?->name, 'The ID of another site does not reach its template.' );
	}

	/**
	 * Tests that deleting a site drops its templates table.
	 */
	public function test_site_deletion_drops_templates(): void {
		global $wpdb;

		$site_id = $this->migrated_site();
		$tables  = array( 'sd_hall_templates', 'sd_event_halls', 'sd_event_seats', 'sd_ticket_types' );

		foreach ( $tables as $table ) {
			$this->assertTrue( $this->table_exists( $wpdb->get_blog_prefix( $site_id ) . $table ) );
		}

		add_filter( 'wpmu_drop_tables', array( new Site_Tables( Migrations::shipped() ), 'add_to_dropped_tables' ), 10, 2 );

		wp_delete_site( $site_id );

		foreach ( $tables as $table ) {
			$this->assertFalse( $this->table_exists( $wpdb->get_blog_prefix( $site_id ) . $table ) );
			$this->assertTrue( $this->table_exists( $wpdb->base_prefix . $table ), 'The main site keeps its tables.' );
		}
	}

	/**
	 * Tests that an event hall and its seats stay on their site, and template and event IDs of another site do not
	 * resolve.
	 */
	public function test_event_halls_are_isolated_per_site(): void {
		global $wpdb;

		$site_id = $this->migrated_site();

		switch_to_blog( $site_id );
		$events    = new Wpdb_Event_Repository( $wpdb );
		$templates = new Wpdb_Hall_Template_Repository( $wpdb );
		$halls     = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$event     = ( new Event_Service( $events, new WordPress_Clock() ) )->create( Event_Test::data() );
		$template  = $templates->insert( Hall_Template::create( 'Other site hall', '', Hall_Layout::from_array( Hall_Layout_Test::document() ), new DateTimeImmutable() ) );
		( new Event_Hall_Service( $events, $templates, $halls, new WordPress_Clock() ) )->assign( $event, 1, $template );
		$this->assertCount( 14, $halls->seats( $event ) );
		restore_current_blog();

		$main = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$this->assertNotSame( 'Other site hall', $main->find( $event )?->template_name, 'The event ID of another site does not reach its hall.' );
		$this->assertNotSame( 14, count( $main->seats( new Event_Id( $event->value() ) ) ) );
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

	/**
	 * Tests that ticket types stay on their site: an ID of another site does not resolve.
	 */
	public function test_ticket_types_are_isolated_per_site(): void {
		global $wpdb;

		$site_id = $this->migrated_site();

		switch_to_blog( $site_id );
		$events = new Wpdb_Event_Repository( $wpdb );
		$types  = new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() );
		$event  = ( new Event_Service( $events, new WordPress_Clock() ) )->create( Event_Test::data() );
		$id     = ( new Ticket_Type_Service( $events, $types, new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() ), new WordPress_Clock() ) )->create( $event, Ticket_Type_Test::data( array( 'name' => 'Other site type' ) ) );
		$this->assertSame( 'Other site type', $types->find( $id )?->data->name );
		restore_current_blog();

		$main = new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() );
		$this->assertNotSame( 'Other site type', $main->find( $id )?->data->name, 'The ID of another site does not reach its type.' );
		$this->assertSame( Migrations::shipped()->latest_version(), (int) get_blog_option( $site_id, 'skaut_dance_events_db_version' ) );
	}

	/**
	 * Tests that the hall map block on one site does not show a public event of another site.
	 */
	public function test_hall_map_block_is_isolated_per_site(): void {
		global $wpdb;

		$site_id = $this->migrated_site();

		switch_to_blog( $site_id );
		$events  = new Wpdb_Event_Repository( $wpdb );
		$service = new Event_Service( $events, new WordPress_Clock() );
		$id      = $service->create( Event_Test::data( array( 'name' => 'Other site ball' ) ) );
		$service->change_status( $id, 1, Event_Status::Preparing );
		$service->change_status( $id, 2, Event_Status::Sales_Open );
		$block = '<!-- wp:skaut-dance-events/hall-map {"event":' . $id->value() . '} /-->';
		$this->assertStringContainsString( 'Tickets are on sale.', do_blocks( $block ) );
		restore_current_blog();

		$this->assertStringContainsString( 'This event is not available.', do_blocks( $block ) );
	}

	/**
	 * Tests that the public REST routes answer 404 for an event of another site.
	 */
	public function test_public_rest_is_isolated_per_site(): void {
		global $wpdb;

		$site_id = $this->migrated_site();

		switch_to_blog( $site_id );
		$service = new Event_Service( new Wpdb_Event_Repository( $wpdb ), new WordPress_Clock() );
		$id      = $service->create( Event_Test::data() );
		$service->change_status( $id, 1, Event_Status::Preparing );
		$service->change_status( $id, 2, Event_Status::Sales_Open );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh server runs rest_api_init again.
		$path                      = sprintf( '/%s/events/%d/availability', Rest_Api::NAMESPACE, $id->value() );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', $path ) )->get_status() );
		restore_current_blog();

		$this->assertSame( 404, rest_do_request( new WP_REST_Request( 'GET', $path ) )->get_status() );
	}

	/**
	 * Tests that a reservation token of one site finds nothing on another.
	 */
	public function test_reservations_are_isolated_per_site(): void {
		global $wpdb;

		$site_id = $this->migrated_site();
		$hash    = hash( 'sha256', 'token' );
		$now     = new DateTimeImmutable();

		switch_to_blog( $site_id );
		$other = new Wpdb_Reservation_Repository( $wpdb, new Savepoint_Transaction() );
		$other->create( new Event_Id( 1 ), $hash, $now->modify( '+15 minutes' ), $now );
		$this->assertNotNull( $other->find( $hash, $now ) );
		restore_current_blog();

		$this->assertNull( ( new Wpdb_Reservation_Repository( $wpdb, new Savepoint_Transaction() ) )->find( $hash, $now ) );
	}
}

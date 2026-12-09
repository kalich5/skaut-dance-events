<?php
/**
 * Contains the Multisite_Events_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Lifecycle\Uninstaller;

/**
 * Tests that events stay on their site (ADR-0001).
 *
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0001_Events
 */
final class Multisite_Events_Test extends Database_Test_Case {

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
	 * Tests that each site sees only its own events, also by ID.
	 */
	public function test_events_are_isolated_per_site(): void {
		global $wpdb;

		$main_count = ( new Wpdb_Event_Repository( $wpdb ) )->count( null );
		$site_id    = $this->migrated_site();

		switch_to_blog( $site_id );
		$repository = new Wpdb_Event_Repository( $wpdb );
		$id         = $repository->insert( $this->event( 'Other site ball' ) );
		$this->assertSame( 1, $repository->count( null ) );
		restore_current_blog();

		$main = new Wpdb_Event_Repository( $wpdb );
		$this->assertSame( $main_count, $main->count( null ) );
		$this->assertNotSame( 'Other site ball', $main->find( $id )?->data->name, 'The ID of another site does not reach its event.' );
	}

	/**
	 * Tests that deleting a site drops its events table.
	 */
	public function test_site_deletion_drops_events(): void {
		global $wpdb;

		$site_id = $this->migrated_site();
		$table   = $wpdb->get_blog_prefix( $site_id ) . 'sd_events';
		$this->assertTrue( $this->table_exists( $table ) );
		add_filter( 'wpmu_drop_tables', array( new Site_Tables( Migrations::shipped() ), 'add_to_dropped_tables' ), 10, 2 );

		wp_delete_site( $site_id );

		$this->assertFalse( $this->table_exists( $table ) );
		$this->assertTrue( $this->table_exists( $wpdb->base_prefix . 'sd_events' ), 'The main site keeps its events.' );
	}

	/**
	 * Tests that uninstall drops the events of sites that asked for it only.
	 */
	public function test_uninstall_honours_the_option(): void {
		global $wpdb;

		$opted_in  = $this->migrated_site();
		$opted_out = $this->migrated_site();
		update_blog_option( $opted_in, Uninstaller::DELETE_DATA_OPTION, true );

		( new Uninstaller( Migrations::shipped(), new Role_Installer() ) )->uninstall();

		$this->assertFalse( $this->table_exists( $wpdb->get_blog_prefix( $opted_in ) . 'sd_events' ) );
		$this->assertTrue( $this->table_exists( $wpdb->get_blog_prefix( $opted_out ) . 'sd_events' ) );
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
	 * A Draft event.
	 *
	 * @param string $name The name.
	 */
	private function event( string $name ): Event {
		$start = new DateTimeImmutable( '2027-03-01 19:00:00 UTC' );

		return Event::create( new Event_Data( $name, '', '', $start, $start->modify( '+6 hours' ), null, null, true ), $start );
	}
}

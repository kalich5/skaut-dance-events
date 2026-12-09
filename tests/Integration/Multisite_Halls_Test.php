<?php
/**
 * Contains the Multisite_Halls_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Lifecycle\Site_Tables;

/**
 * Tests that hall templates stay on their site (ADR-0001).
 *
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0002_Hall_Templates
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
		$table   = $wpdb->get_blog_prefix( $site_id ) . 'sd_hall_templates';
		$this->assertTrue( $this->table_exists( $table ) );
		add_filter( 'wpmu_drop_tables', array( new Site_Tables( Migrations::shipped() ), 'add_to_dropped_tables' ), 10, 2 );

		wp_delete_site( $site_id );

		$this->assertFalse( $this->table_exists( $table ) );
		$this->assertTrue( $this->table_exists( $wpdb->base_prefix . 'sd_hall_templates' ), 'The main site keeps its templates.' );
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

<?php
/**
 * Contains the Multisite_Schema_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Schema_Site_Provisioner;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Lifecycle\Uninstaller;
use SkautDance\Events\Tests\Integration\Fixtures\Create_Table_Migration;

/**
 * Tests per-site schemas on a multisite network (ADR-0001, ADR-0008, ADR-0011).
 *
 * @covers \SkautDance\Events\Lifecycle\Activator
 * @covers \SkautDance\Events\Lifecycle\Schema_Site_Provisioner
 * @covers \SkautDance\Events\Lifecycle\Site_Tables
 * @covers \SkautDance\Events\Lifecycle\Uninstaller
 * @covers \SkautDance\Events\Infrastructure\Database\Migrator
 */
final class Multisite_Schema_Test extends Database_Test_Case {

	private const BASENAME = 'skaut-dance-events/skaut-dance-events.php';

	/**
	 * Above the shipped versions: the plugin itself migrates new sites of a network where it is active.
	 */
	private const FIXTURE_VERSION = 100;

	/**
	 * The fixture migrations.
	 *
	 * @var Migrations
	 */
	private Migrations $migrations;

	/**
	 * The activator with the schema provisioner.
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

		$this->migrations = new Migrations( array( new Create_Table_Migration( self::FIXTURE_VERSION, 'fixture_a' ) ) );
		$this->activator  = new Activator( new Schema_Site_Provisioner( new Migrator( $this->migrations ) ), self::BASENAME );
	}

	/**
	 * Tests that network activation creates the tables of every site with its own prefix.
	 */
	public function test_network_activation_migrates_every_site(): void {
		$site_ids = self::factory()->blog->create_many( 2 );

		$this->activator->activate( true );

		foreach ( array_merge( array( get_current_blog_id() ), $site_ids ) as $site_id ) {
			$this->assertTrue( $this->table_exists( $this->table( (int) $site_id ) ), "Site $site_id has its table." );
			$this->assertSame( self::FIXTURE_VERSION, (int) get_blog_option( (int) $site_id, Migrator::VERSION_OPTION ) );
		}
	}

	/**
	 * Tests that a new site of a network where the plugin is network-active gets its tables.
	 */
	public function test_new_site_is_migrated(): void {
		update_site_option( 'active_sitewide_plugins', array( self::BASENAME => time() ) );
		add_action( 'wp_initialize_site', array( $this->activator, 'provision_new_site' ), 200 );

		$site_id = self::factory()->blog->create();

		$this->assertTrue( $this->table_exists( $this->table( $site_id ) ) );
		$this->assertFalse( $this->table_exists( $this->table( get_current_blog_id() ) ), 'Other sites are untouched.' );
	}

	/**
	 * Tests that deleting a site drops only that site's tables.
	 */
	public function test_site_deletion_drops_only_its_tables(): void {
		$deleted = self::factory()->blog->create();
		$kept    = self::factory()->blog->create();
		$this->activator->activate( true );
		add_filter( 'wpmu_drop_tables', array( new Site_Tables( $this->migrations ), 'add_to_dropped_tables' ), 10, 2 );

		wp_delete_site( $deleted );

		$this->assertFalse( $this->table_exists( $this->table( $deleted ) ) );
		$this->assertTrue( $this->table_exists( $this->table( $kept ) ) );
		$this->assertTrue( $this->table_exists( $this->table( get_current_blog_id() ) ) );
	}

	/**
	 * Tests that uninstall drops tables only on sites that asked for it.
	 */
	public function test_uninstall_honours_the_option_per_site(): void {
		$opted_in  = self::factory()->blog->create();
		$opted_out = self::factory()->blog->create();
		$this->activator->activate( true );
		update_blog_option( $opted_in, Uninstaller::DELETE_DATA_OPTION, true );

		( new Uninstaller( $this->migrations, new Role_Installer() ) )->uninstall();

		$this->assertFalse( $this->table_exists( $this->table( $opted_in ) ) );
		$this->assertTrue( $this->table_exists( $this->table( $opted_out ) ) );
		$this->assertTrue( $this->table_exists( $this->table( get_current_blog_id() ) ) );
	}

	/**
	 * The full name of the fixture table of a site.
	 *
	 * @param int $site_id The site ID.
	 */
	private function table( int $site_id ): string {
		global $wpdb;

		return $wpdb->get_blog_prefix( $site_id ) . 'sd_fixture_a';
	}
}

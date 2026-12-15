<?php
/**
 * Contains the Uninstaller_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Uninstaller;
use SkautDance\Events\Tests\Integration\Fixtures\Create_Table_Migration;

/**
 * Tests the uninstall data policy (ADR-0011).
 *
 * @covers \SkautDance\Events\Lifecycle\Uninstaller
 */
final class Uninstaller_Test extends Database_Test_Case {

	/**
	 * The fixture migrations.
	 *
	 * @var Migrations
	 */
	private Migrations $migrations;

	/**
	 * Migrates the site with a fixture table.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->migrations = new Migrations( array( new Create_Table_Migration( 1, 'fixture_a' ) ) );
		( new Migrator( $this->migrations ) )->migrate();
	}

	/**
	 * Tests that by default the tables and the schema version are kept.
	 */
	public function test_keeps_data_by_default(): void {
		global $wpdb;

		update_option( Migrator::ERROR_OPTION, array( 'version' => 1 ) );

		( new Uninstaller( $this->migrations, new Role_Installer() ) )->uninstall();

		$this->assertTrue( $this->table_exists( $wpdb->prefix . 'sd_fixture_a' ) );
		$this->assertSame( 1, (int) get_option( Migrator::VERSION_OPTION ) );
		$this->assertFalse( get_option( Migrator::ERROR_OPTION ) );
	}

	/**
	 * Tests that the tables and options are removed when the site asked for it.
	 */
	public function test_deletes_data_when_enabled(): void {
		global $wpdb;

		update_option( Uninstaller::DELETE_DATA_OPTION, true );

		( new Uninstaller( $this->migrations, new Role_Installer() ) )->uninstall();

		$this->assertFalse( $this->table_exists( $wpdb->prefix . 'sd_fixture_a' ) );
		$this->assertFalse( get_option( Migrator::VERSION_OPTION ) );
		$this->assertFalse( get_option( Uninstaller::DELETE_DATA_OPTION ) );
	}
}

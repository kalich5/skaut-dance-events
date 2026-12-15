<?php
/**
 * Contains the Database_Test_Case class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\Database\Migration;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Tests\Integration\Fixtures\Create_Table_Migration;
use WP_UnitTestCase;

/**
 * Base for tests that create plugin tables.
 *
 * The WordPress test suite turns `CREATE TABLE` into temporary tables, which keeps the per-test rollback working.
 * Temporary tables are not listed by `SHOW TABLES`, so existence is checked by querying the table.
 */
abstract class Database_Test_Case extends WP_UnitTestCase {

	/**
	 * Starts every test unmigrated: the plugin migrates the main site with the shipped migrations when it loads.
	 */
	public function set_up(): void {
		parent::set_up();

		delete_option( Migrator::VERSION_OPTION );
	}

	/**
	 * Drops the tables created by fixture migrations.
	 */
	public function tear_down(): void {
		global $wpdb;

		foreach ( Create_Table_Migration::$created as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test clean-up.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}

		Create_Table_Migration::$created = array();

		parent::tear_down();
	}

	/**
	 * A migrator for fixture migrations.
	 *
	 * @param list<Migration> $migrations The migrations.
	 */
	protected function migrator( array $migrations ): Migrator {
		return new Migrator( new Migrations( $migrations ) );
	}

	/**
	 * Whether a table exists (including temporary tables).
	 *
	 * @param string $table The full table name.
	 */
	protected function table_exists( string $table ): bool {
		global $wpdb;

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test helper.
		$result = $wpdb->query( "SELECT 1 FROM `{$table}` LIMIT 0" );
		$wpdb->suppress_errors( $suppress );

		return false !== $result;
	}
}

<?php
/**
 * Contains the Failing_Migration class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration\Fixtures;

use RuntimeException;
use SkautDance\Events\Infrastructure\Database\Migration;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * A test migration that fails, either by throwing or with a database error.
 */
final class Failing_Migration implements Migration {

	/**
	 * Constructs the migration.
	 *
	 * @param int  $version   The version.
	 * @param bool $sql_error Fail with a database error instead of an exception.
	 */
	public function __construct( private readonly int $version, private readonly bool $sql_error = false ) {}

	/**
	 * The version.
	 */
	public function version(): int {
		return $this->version;
	}

	/**
	 * No tables.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array();
	}

	/**
	 * Fails.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names.
	 *
	 * @throws RuntimeException Unless failing with a database error.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		if ( ! $this->sql_error ) {
			throw new RuntimeException( 'Migration failed.' );
		}

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Invalid on purpose.
		$wpdb->query( 'CREATE TABLE invalid syntax (' );
		$wpdb->suppress_errors( $suppress );
	}
}

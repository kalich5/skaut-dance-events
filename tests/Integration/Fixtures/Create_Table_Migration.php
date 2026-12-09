<?php
/**
 * Contains the Create_Table_Migration class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration\Fixtures;

use SkautDance\Events\Infrastructure\Database\Migration;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * A test migration creating one small table, following the migration conventions.
 */
final class Create_Table_Migration implements Migration {

	/**
	 * Full names of every table created by fixtures, for clean-up.
	 *
	 * @var list<string>
	 */
	public static array $created = array();

	/**
	 * Constructs the migration.
	 *
	 * @param int    $version The version.
	 * @param string $table   The short table name.
	 */
	public function __construct( private readonly int $version, private readonly string $table ) {}

	/**
	 * The version.
	 */
	public function version(): int {
		return $this->version;
	}

	/**
	 * The short table names.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( $this->table );
	}

	/**
	 * Creates the table.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$name            = $tables->get( $this->table );
		self::$created[] = $name;
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test schema.
		$wpdb->query( "CREATE TABLE IF NOT EXISTS `{$name}` (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY  (id)) ENGINE=InnoDB {$charset_collate}" );
	}
}

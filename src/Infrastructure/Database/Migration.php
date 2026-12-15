<?php
/**
 * Contains the Migration interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * One step of the plugin's database schema for a site.
 *
 * Conventions: `CREATE TABLE IF NOT EXISTS`, InnoDB, `$wpdb->get_charset_collate()`, explicit primary keys and
 * indexes, table names only from `Table_Names`, no foreign keys to WordPress core tables.
 */
interface Migration {

	/**
	 * The schema version this migration brings the site to; strictly increasing across migrations.
	 */
	public function version(): int;

	/**
	 * The short names of the tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array;

	/**
	 * Applies the migration to the current site.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names of the current site.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void;
}

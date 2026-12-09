<?php
/**
 * Contains the Migration_0001_Events class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Creates the events table (phase 05). Never change a shipped migration; add a new one.
 */
final class Migration_0001_Events implements Migration {

	/**
	 * The schema version.
	 */
	public function version(): int {
		return 1;
	}

	/**
	 * The created tables.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'events' );
	}

	/**
	 * Creates the table. All times are UTC.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names of the current site.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$table           = $tables->get( 'events' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with a validated table name.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$table}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				name VARCHAR(200) NOT NULL,
				venue VARCHAR(200) NOT NULL DEFAULT '',
				notes TEXT NOT NULL,
				starts_at DATETIME NOT NULL,
				ends_at DATETIME NOT NULL,
				sales_start DATETIME NULL DEFAULT NULL,
				sales_end DATETIME NULL DEFAULT NULL,
				auto_cancel_unpaid TINYINT(1) NOT NULL DEFAULT 1,
				status VARCHAR(20) NOT NULL,
				version INT UNSIGNED NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY starts_at (starts_at)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

<?php
/**
 * Contains the Migration_0002_Hall_Templates class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Creates the hall templates table (phase 06). Never change a shipped migration; add a new one.
 */
final class Migration_0002_Hall_Templates implements Migration {

	/**
	 * The schema version.
	 */
	public function version(): int {
		return 2;
	}

	/**
	 * The created tables.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'hall_templates' );
	}

	/**
	 * Creates the table. The layout is a validated JSON document (ADR-0016); times are UTC.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names of the current site.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$table           = $tables->get( 'hall_templates' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with a validated table name.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$table}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				name VARCHAR(200) NOT NULL,
				description TEXT NOT NULL,
				layout LONGTEXT NOT NULL,
				layout_schema SMALLINT UNSIGNED NOT NULL,
				seat_count INT UNSIGNED NOT NULL DEFAULT 0,
				version INT UNSIGNED NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY name (name)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

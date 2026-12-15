<?php
/**
 * Contains the Migration_0003_Event_Halls class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Creates the event hall snapshot tables (phase 08, ADR-0018). Never change a shipped migration; add a new one.
 */
final class Migration_0003_Event_Halls implements Migration {

	/**
	 * The schema version.
	 */
	public function version(): int {
		return 3;
	}

	/**
	 * The created tables.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'event_halls', 'event_seats' );
	}

	/**
	 * Creates the tables. The template ID has no foreign key: the template may be deleted later.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names of the current site.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$halls           = $tables->get( 'event_halls' );
		$seats           = $tables->get( 'event_seats' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$halls}` (
				event_id BIGINT UNSIGNED NOT NULL,
				template_id BIGINT UNSIGNED NULL,
				template_name VARCHAR(200) NOT NULL,
				template_version INT UNSIGNED NOT NULL,
				layout LONGTEXT NOT NULL,
				seat_count INT UNSIGNED NOT NULL DEFAULT 0,
				table_count INT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (event_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$seats}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_id BIGINT UNSIGNED NOT NULL,
				seat_key VARCHAR(40) NOT NULL,
				object_id VARCHAR(32) NOT NULL,
				table_number VARCHAR(20) NULL,
				seat_number SMALLINT UNSIGNED NULL,
				seat_row VARCHAR(20) NULL,
				label VARCHAR(50) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY event_seat (event_id, seat_key),
				KEY event_object (event_id, object_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

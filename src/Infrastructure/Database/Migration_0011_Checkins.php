<?php
/**
 * Contains the Migration_0011_Checkins class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * The check-in of tickets and its log (ADR-0035).
 */
final class Migration_0011_Checkins implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 11;
	}

	/**
	 * The tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'checkins', 'checkin_log' );
	}

	/**
	 * Creates the tables.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$checkins        = $tables->get( 'checkins' );
		$log             = $tables->get( 'checkin_log' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$checkins}` (
				order_item_id BIGINT UNSIGNED NOT NULL,
				event_id BIGINT UNSIGNED NOT NULL,
				operator BIGINT UNSIGNED NOT NULL,
				checked_in_at DATETIME NOT NULL,
				PRIMARY KEY  (order_item_id),
				KEY event_id (event_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$log}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				order_item_id BIGINT UNSIGNED NOT NULL,
				action VARCHAR(20) NOT NULL,
				operator BIGINT UNSIGNED NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY order_item_id (order_item_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

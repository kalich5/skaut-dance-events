<?php
/**
 * Contains the Migration_0007_Order_History class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * The history of order status changes: who, when, why (ADR-0025).
 */
final class Migration_0007_Order_History implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 7;
	}

	/**
	 * The tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'order_history' );
	}

	/**
	 * Creates the table.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$history         = $tables->get( 'order_history' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$history}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				order_id BIGINT UNSIGNED NOT NULL,
				from_status VARCHAR(20) NULL DEFAULT NULL,
				to_status VARCHAR(20) NOT NULL,
				actor BIGINT UNSIGNED NULL DEFAULT NULL,
				reason VARCHAR(40) NOT NULL,
				note VARCHAR(500) NULL DEFAULT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY order_id (order_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

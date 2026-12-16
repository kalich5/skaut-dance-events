<?php
/**
 * Contains the Migration_0008_Emails class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * The email queue, which is also the delivery log (ADR-0027). One email of a type per order.
 */
final class Migration_0008_Emails implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 8;
	}

	/**
	 * The tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'email_queue' );
	}

	/**
	 * Creates the table.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$queue           = $tables->get( 'email_queue' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$queue}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				order_id BIGINT UNSIGNED NOT NULL,
				type VARCHAR(30) NOT NULL,
				status VARCHAR(10) NOT NULL DEFAULT 'pending',
				attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
				next_attempt_at DATETIME NOT NULL,
				last_error VARCHAR(200) NULL DEFAULT NULL,
				created_at DATETIME NOT NULL,
				sent_at DATETIME NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY order_type (order_id, type),
				KEY status_next (status, next_attempt_at)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

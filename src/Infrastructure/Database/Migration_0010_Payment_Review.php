<?php
/**
 * Contains the Migration_0010_Payment_Review class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * The review reason and the manual resolution of a payment (ADR-0029).
 */
final class Migration_0010_Payment_Review implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 10;
	}

	/**
	 * The tables this migration creates: none, it extends `payments`.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array();
	}

	/**
	 * Adds the columns.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$payments = $tables->get( 'payments' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with a validated table name.
		$wpdb->query(
			"ALTER TABLE `{$payments}`
				ADD COLUMN review_reason VARCHAR(20) NULL DEFAULT NULL AFTER status,
				ADD COLUMN resolved_by BIGINT UNSIGNED NULL DEFAULT NULL,
				ADD COLUMN resolved_at DATETIME NULL DEFAULT NULL,
				ADD COLUMN note VARCHAR(500) NULL DEFAULT NULL,
				ADD KEY order_id (order_id)"
		);
		// phpcs:enable
	}
}

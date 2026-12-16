<?php
/**
 * Contains the Migration_0013_Order_Due_Index class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * An index for the expiry and reminder runs, which look for orders by status and due date (ADR-0040).
 */
final class Migration_0013_Order_Due_Index implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 13;
	}

	/**
	 * The tables this migration creates: none, it indexes `orders`.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array();
	}

	/**
	 * Adds the index unless it exists.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$orders = $tables->get( 'orders' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with a validated table name.
		if ( null === $wpdb->get_row( "SHOW INDEX FROM `{$orders}` WHERE Key_name = 'status_due'" ) ) {
			$wpdb->query( "ALTER TABLE `{$orders}` ADD KEY status_due (status, due_at)" );
		}
		// phpcs:enable
	}
}

<?php
/**
 * Contains the Migration_0012_Anonymization class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * When the personal data of an order was anonymized (ADR-0039).
 */
final class Migration_0012_Anonymization implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 12;
	}

	/**
	 * The tables this migration creates: none, it extends `orders`.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array();
	}

	/**
	 * Adds the column.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$orders = $tables->get( 'orders' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with a validated table name.
		if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $orders, 'anonymized_at' ) ) ) {
			$wpdb->query( "ALTER TABLE `{$orders}` ADD COLUMN anonymized_at DATETIME NULL DEFAULT NULL" );
		}
		// phpcs:enable
	}
}

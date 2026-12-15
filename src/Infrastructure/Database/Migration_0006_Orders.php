<?php
/**
 * Contains the Migration_0006_Orders class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Orders, one item per ticket, sold seats and the variable symbol sequence (ADR-0024).
 * The primary key of the sold seats lets the database refuse selling a seat twice.
 */
final class Migration_0006_Orders implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 6;
	}

	/**
	 * The tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'orders', 'order_items', 'sold_seats', 'variable_symbols' );
	}

	/**
	 * Creates the tables.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$orders          = $tables->get( 'orders' );
		$items           = $tables->get( 'order_items' );
		$sold            = $tables->get( 'sold_seats' );
		$symbols         = $tables->get( 'variable_symbols' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$orders}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_id BIGINT UNSIGNED NOT NULL,
				variable_symbol CHAR(10) NOT NULL,
				status VARCHAR(20) NOT NULL,
				first_name VARCHAR(100) NOT NULL,
				last_name VARCHAR(100) NOT NULL,
				email VARCHAR(254) NOT NULL,
				phone VARCHAR(20) NOT NULL,
				total_amount BIGINT NOT NULL,
				currency CHAR(3) NOT NULL,
				due_at DATETIME NOT NULL,
				consented_at DATETIME NOT NULL,
				created_at DATETIME NOT NULL,
				version INT UNSIGNED NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				UNIQUE KEY variable_symbol (variable_symbol),
				KEY event_status (event_id, status)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$items}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				order_id BIGINT UNSIGNED NOT NULL,
				event_id BIGINT UNSIGNED NOT NULL,
				ticket_type_id BIGINT UNSIGNED NOT NULL,
				type_name VARCHAR(200) NOT NULL,
				seat_key VARCHAR(40) NULL DEFAULT NULL,
				table_id VARCHAR(40) NULL DEFAULT NULL,
				whole_table TINYINT(1) NOT NULL DEFAULT 0,
				unit_amount BIGINT NOT NULL,
				currency CHAR(3) NOT NULL,
				attendee_name VARCHAR(100) NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY order_id (order_id),
				KEY event_ticket_type (event_id, ticket_type_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$sold}` (
				event_id BIGINT UNSIGNED NOT NULL,
				seat_key VARCHAR(40) NOT NULL,
				order_id BIGINT UNSIGNED NOT NULL,
				PRIMARY KEY  (event_id, seat_key),
				KEY order_id (order_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$symbols}` (
				year SMALLINT UNSIGNED NOT NULL,
				last INT UNSIGNED NOT NULL,
				PRIMARY KEY  (year)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

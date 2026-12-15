<?php
/**
 * Contains the Migration_0004_Ticket_Types class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Creates the ticket types table and adds the ticket type to event seats (phase 09, ADR-0019). Never change a
 * shipped migration; add a new one.
 */
final class Migration_0004_Ticket_Types implements Migration {

	/**
	 * The schema version.
	 */
	public function version(): int {
		return 4;
	}

	/**
	 * The created tables.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'ticket_types' );
	}

	/**
	 * Creates the table and the seat column; safe to run again after a partial failure.
	 *
	 * @param wpdb        $wpdb   The database connection.
	 * @param Table_Names $tables The table names of the current site.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$types           = $tables->get( 'ticket_types' );
		$seats           = $tables->get( 'event_seats' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$types}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_id BIGINT UNSIGNED NOT NULL,
				name VARCHAR(100) NOT NULL,
				description TEXT NOT NULL,
				kind VARCHAR(20) NOT NULL,
				price BIGINT UNSIGNED NOT NULL,
				table_price BIGINT UNSIGNED NULL DEFAULT NULL,
				currency CHAR(3) NOT NULL,
				capacity INT UNSIGNED NULL DEFAULT NULL,
				sales_start DATETIME NULL DEFAULT NULL,
				sales_end DATETIME NULL DEFAULT NULL,
				visibility VARCHAR(20) NOT NULL,
				active TINYINT(1) NOT NULL DEFAULT 1,
				version INT UNSIGNED NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY event (event_id)
			) ENGINE=InnoDB {$charset_collate}"
		);

		if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $seats, 'ticket_type_id' ) ) ) {
			$wpdb->query( "ALTER TABLE `{$seats}` ADD COLUMN ticket_type_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY event_ticket_type (event_id, ticket_type_id)" );
		}
		// phpcs:enable
	}
}

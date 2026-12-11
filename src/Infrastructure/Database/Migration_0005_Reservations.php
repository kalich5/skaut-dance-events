<?php
/**
 * Contains the Migration_0005_Reservations class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Reservations, their items and seat holds, and the ticket limit of events (ADR-0022).
 * The primary key of the holds lets the database refuse a second hold on a seat.
 */
final class Migration_0005_Reservations implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 5;
	}

	/**
	 * The tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'reservations', 'reservation_items', 'seat_holds' );
	}

	/**
	 * Creates the tables and adds the event column.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$events          = $tables->get( 'events' );
		$reservations    = $tables->get( 'reservations' );
		$items           = $tables->get( 'reservation_items' );
		$holds           = $tables->get( 'seat_holds' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$reservations}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_id BIGINT UNSIGNED NOT NULL,
				token_hash CHAR(64) NOT NULL,
				expires_at DATETIME NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token_hash (token_hash),
				KEY expires_at (expires_at)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$items}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				reservation_id BIGINT UNSIGNED NOT NULL,
				event_id BIGINT UNSIGNED NOT NULL,
				ticket_type_id BIGINT UNSIGNED NOT NULL,
				object_id VARCHAR(40) NULL DEFAULT NULL,
				whole_table TINYINT(1) NOT NULL DEFAULT 0,
				quantity SMALLINT UNSIGNED NOT NULL,
				PRIMARY KEY  (id),
				KEY reservation (reservation_id),
				KEY event_ticket_type (event_id, ticket_type_id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$holds}` (
				event_id BIGINT UNSIGNED NOT NULL,
				seat_key VARCHAR(40) NOT NULL,
				reservation_id BIGINT UNSIGNED NOT NULL,
				item_id BIGINT UNSIGNED NOT NULL,
				expires_at DATETIME NOT NULL,
				PRIMARY KEY  (event_id, seat_key),
				KEY item (item_id),
				KEY expires_at (expires_at)
			) ENGINE=InnoDB {$charset_collate}"
		);

		if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $events, 'max_tickets' ) ) ) {
			$wpdb->query( "ALTER TABLE `{$events}` ADD COLUMN max_tickets SMALLINT UNSIGNED NOT NULL DEFAULT 20" );
		}
		// phpcs:enable
	}
}

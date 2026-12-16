<?php
/**
 * Contains the Migration_0009_Payments class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use wpdb;

/**
 * Imported bank statements and their incoming payments (ADR-0028). A payment is stored once per fingerprint.
 */
final class Migration_0009_Payments implements Migration {

	/**
	 * The schema version this migration brings the site to.
	 */
	public function version(): int {
		return 9;
	}

	/**
	 * The tables this migration creates.
	 *
	 * @return list<string>
	 */
	public function tables(): array {
		return array( 'payment_batches', 'payments' );
	}

	/**
	 * Creates the tables.
	 *
	 * @param wpdb        $wpdb   The database.
	 * @param Table_Names $tables The site's table names.
	 */
	public function up( wpdb $wpdb, Table_Names $tables ): void {
		$batches         = $tables->get( 'payment_batches' );
		$payments        = $tables->get( 'payments' );
		$charset_collate = $wpdb->get_charset_collate();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema with validated table names.
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$batches}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				file_name VARCHAR(190) NOT NULL,
				format VARCHAR(20) NOT NULL,
				rows_total INT UNSIGNED NOT NULL DEFAULT 0,
				rows_imported INT UNSIGNED NOT NULL DEFAULT 0,
				rows_duplicate INT UNSIGNED NOT NULL DEFAULT 0,
				rows_skipped INT UNSIGNED NOT NULL DEFAULT 0,
				rows_invalid INT UNSIGNED NOT NULL DEFAULT 0,
				imported_by BIGINT UNSIGNED NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id)
			) ENGINE=InnoDB {$charset_collate}"
		);
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$payments}` (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				batch_id BIGINT UNSIGNED NOT NULL,
				bank_tx_id VARCHAR(64) NULL DEFAULT NULL,
				fingerprint CHAR(64) NOT NULL,
				booked_on DATE NOT NULL,
				amount_minor BIGINT NOT NULL,
				currency CHAR(3) NOT NULL,
				variable_symbol VARCHAR(10) NOT NULL DEFAULT '',
				counter_account VARCHAR(50) NOT NULL DEFAULT '',
				message VARCHAR(140) NOT NULL DEFAULT '',
				status VARCHAR(20) NOT NULL DEFAULT 'unmatched',
				order_id BIGINT UNSIGNED NULL DEFAULT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY fingerprint (fingerprint),
				KEY batch_id (batch_id),
				KEY variable_symbol (variable_symbol),
				KEY status (status)
			) ENGINE=InnoDB {$charset_collate}"
		);
		// phpcs:enable
	}
}

<?php
/**
 * Contains the Wpdb_Transaction class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Database;

use RuntimeException;
use Throwable;
use wpdb;

/**
 * An InnoDB transaction on the WordPress connection. Not nestable: START TRANSACTION commits an open one.
 */
final class Wpdb_Transaction implements Transaction {

	/**
	 * Constructs the transaction runner.
	 *
	 * @param wpdb $wpdb The database connection.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * Runs the work and commits it, or rolls it back and rethrows when the work throws.
	 *
	 * @param callable(): void $work The work.
	 *
	 * @throws RuntimeException If the transaction cannot start or commit.
	 * @throws Throwable Whatever the work throws, after the rollback.
	 */
	public function run( callable $work ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		if ( false === $this->wpdb->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'The transaction could not start.' );
		}

		try {
			$work();
		} catch ( Throwable $exception ) {
			$this->wpdb->query( 'ROLLBACK' );

			throw $exception;
		}

		if ( false === $this->wpdb->query( 'COMMIT' ) ) {
			$this->wpdb->query( 'ROLLBACK' );

			throw new RuntimeException( 'The transaction could not commit.' );
		}
		// phpcs:enable
	}
}

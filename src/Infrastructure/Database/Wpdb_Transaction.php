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
	 * How many times the work runs at most.
	 */
	private const ATTEMPTS = 3;

	/**
	 * Constructs the transaction runner.
	 *
	 * @param wpdb $wpdb The database connection.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * Runs the work and commits it, or rolls it back and rethrows when the work throws. When MySQL chose this
	 * transaction as a deadlock victim, the work runs again, at most ATTEMPTS times in
	 * all: every caller's work only touches the database, so a fresh run is safe (load test, ADR-0045).
	 *
	 * @param callable(): void $work The work.
	 *
	 * @throws Throwable Whatever the work throws (or a failed start or commit), after the rollback.
	 */
	public function run( callable $work ): void {
		for ( $attempt = 1; ; $attempt++ ) {
			try {
				$this->attempt( $work );

				return;
			} catch ( Throwable $exception ) {
				if ( self::ATTEMPTS <= $attempt || ! $this->deadlock() ) {
					throw $exception;
				}

				usleep( random_int( 5_000, 30_000 ) * $attempt );
			}
		}
	}

	/**
	 * One run of the work in a transaction.
	 *
	 * @param callable(): void $work The work.
	 *
	 * @throws RuntimeException If the transaction cannot start or commit.
	 * @throws Throwable Whatever the work throws, after the rollback.
	 */
	private function attempt( callable $work ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		if ( false === $this->wpdb->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'The transaction could not start.' );
		}

		try {
			$work();
		} catch ( Throwable $exception ) {
			$error = $this->wpdb->last_error;
			$this->wpdb->query( 'ROLLBACK' );
			$this->wpdb->last_error = $error;

			throw $exception;
		}

		if ( false === $this->wpdb->query( 'COMMIT' ) ) {
			$error = $this->wpdb->last_error;
			$this->wpdb->query( 'ROLLBACK' );
			$this->wpdb->last_error = $error;

			throw new RuntimeException( 'The transaction could not commit.' );
		}
		// phpcs:enable
	}

	/**
	 * Whether MySQL rolled the transaction back as a deadlock victim (error 1213).
	 */
	private function deadlock(): bool {
		return str_contains( $this->wpdb->last_error, 'Deadlock found' );
	}
}

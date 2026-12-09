<?php
/**
 * Contains the Savepoint_Transaction class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\Database\Transaction;
use Throwable;

/**
 * A transaction as a savepoint inside the test's own transaction, so the per-test rollback of the WordPress test
 * suite keeps working. `Wpdb_Transaction` would commit that outer transaction (START TRANSACTION is not nestable).
 */
final class Savepoint_Transaction implements Transaction {

	/**
	 * Runs the work and releases the savepoint, or rolls back to it and rethrows.
	 *
	 * @param callable(): void $work The work.
	 *
	 * @throws Throwable Whatever the work throws, after the rollback.
	 */
	public function run( callable $work ): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test transaction control.
		$wpdb->query( 'SAVEPOINT sde_test' );

		try {
			$work();
		} catch ( Throwable $exception ) {
			$wpdb->query( 'ROLLBACK TO SAVEPOINT sde_test' );

			throw $exception;
		}

		$wpdb->query( 'RELEASE SAVEPOINT sde_test' );
		// phpcs:enable
	}
}

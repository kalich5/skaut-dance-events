<?php
/**
 * Contains the Wpdb_Transaction_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use RuntimeException;
use SkautDance\Events\Infrastructure\Database\Wpdb_Transaction;
use WP_UnitTestCase;

/**
 * Tests commit and rollback of the real transaction on a temporary table. START TRANSACTION commits the test's own
 * transaction, so this test writes nothing else.
 *
 * @covers \SkautDance\Events\Infrastructure\Database\Wpdb_Transaction
 */
final class Wpdb_Transaction_Test extends WP_UnitTestCase {

	/**
	 * Tests that the work is committed, or rolled back when it throws.
	 */
	public function test_commit_and_rollback(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Test table.
		$wpdb->query( 'CREATE TEMPORARY TABLE sde_transaction_test (id INT NOT NULL) ENGINE=InnoDB' );
		$transaction = new Wpdb_Transaction( $wpdb );

		$transaction->run( static fn() => $wpdb->query( 'INSERT INTO sde_transaction_test VALUES (1)' ) );

		try {
			$transaction->run(
				static function () use ( $wpdb ): void {
					$wpdb->query( 'INSERT INTO sde_transaction_test VALUES (2)' );

					throw new RuntimeException( 'Failure.' );
				}
			);
			$this->fail( 'The exception must be rethrown.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Failure.', $exception->getMessage() );
		}

		$this->assertSame( array( '1' ), $wpdb->get_col( 'SELECT id FROM sde_transaction_test ORDER BY id' ) );
		$wpdb->query( 'DROP TEMPORARY TABLE sde_transaction_test' );
		// phpcs:enable
	}
}

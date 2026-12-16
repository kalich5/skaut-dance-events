<?php
/**
 * Contains the Wpdb_Payment_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Payment\Parsed_Statement;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Imported statements and payments of the current site in `sd_payment_batches` and `sd_payments` (ADR-0028).
 * The UNIQUE fingerprint makes re-imports add nothing, also when two imports run at once.
 */
final class Wpdb_Payment_Repository {

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb        $wpdb        The database.
	 * @param Transaction $transaction The transaction runner.
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction ) {}

	/**
	 * The fingerprints that are already stored.
	 *
	 * @param list<string> $fingerprints The fingerprints to look up.
	 *
	 * @return list<string>
	 */
	public function existing( array $fingerprints ): array {
		$found = array();

		foreach ( array_chunk( array_values( array_unique( $fingerprints ) ), 500 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; prepared inline with %i and one %s per value.
			$found = array_merge( $found, $this->wpdb->get_col( $this->wpdb->prepare( "SELECT fingerprint FROM %i WHERE fingerprint IN ({$placeholders})", $this->table( 'payments' ), ...$chunk ) ?? '' ) );
		}

		return array_map( 'strval', $found );
	}

	/**
	 * Stores a statement as one batch; payments that are already stored are counted as duplicates.
	 *
	 * @param string            $file_name The sanitized file name.
	 * @param string            $format    `fio` or `mapped`.
	 * @param int               $user_id   Who imported it.
	 * @param Parsed_Statement  $statement The parsed statement.
	 * @param DateTimeImmutable $now       The current time.
	 *
	 * @return array{batch: int, imported: int, duplicate: int}
	 *
	 * @throws RuntimeException If a statement fails.
	 */
	public function import( string $file_name, string $format, int $user_id, Parsed_Statement $statement, DateTimeImmutable $now ): array {
		$result = array(
			'batch'     => 0,
			'imported'  => 0,
			'duplicate' => 0,
		);

		$this->transaction->run(
			function () use ( $file_name, $format, $user_id, $statement, $now, &$result ): void {
				$batches  = $this->table( 'payment_batches' );
				$payments = $this->table( 'payments' );
				$created  = $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
				if ( false === $this->wpdb->query( $this->wpdb->prepare( 'INSERT INTO %i (file_name, format, rows_total, rows_skipped, rows_invalid, imported_by, created_at) VALUES (%s, %s, %d, %d, %d, %d, %s)', $batches, mb_substr( $file_name, 0, 190 ), $format, $statement->rows, $statement->skipped, count( $statement->errors ), $user_id, $created ) ?? '' ) ) {
					throw new RuntimeException( 'The import batch could not be stored.' );
				}

				$result['batch'] = (int) $this->wpdb->insert_id;

				foreach ( $statement->payments as $payment ) {
					$inserted = $this->wpdb->query( $this->wpdb->prepare( 'INSERT IGNORE INTO %i (batch_id, bank_tx_id, fingerprint, booked_on, amount_minor, currency, variable_symbol, counter_account, message, status, created_at) VALUES (%d, NULLIF(%s, \'\'), %s, %s, %d, %s, %s, %s, %s, %s, %s)', $payments, $result['batch'], (string) $payment->transaction_id, $payment->fingerprint(), $payment->booked_on->format( 'Y-m-d' ), $payment->amount->minor_amount(), $payment->amount->currency()->code(), $payment->variable_symbol, $payment->counter_account, $payment->message, 'unmatched', $created ) ?? '' );

					if ( false === $inserted ) {
						throw new RuntimeException( 'A payment could not be stored.' );
					}

					$inserted > 0 ? ++$result['imported'] : ++$result['duplicate'];
				}

				$this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET rows_imported = %d, rows_duplicate = %d WHERE id = %d', $batches, $result['imported'], $result['duplicate'], $result['batch'] ) ?? '' );
				// phpcs:enable
			}
		);

		return $result;
	}

	/**
	 * A page of payments, newest booking first.
	 *
	 * @param int $page     The page, from 1.
	 * @param int $per_page Payments per page.
	 *
	 * @return list<array{booked_on: string, amount_minor: string, currency: string, variable_symbol: string, counter_account: string, message: string, status: string, batch_id: string}>
	 */
	public function page( int $page, int $per_page ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT booked_on, amount_minor, currency, variable_symbol, counter_account, message, status, batch_id FROM %i ORDER BY booked_on DESC, id DESC LIMIT %d OFFSET %d', $this->table( 'payments' ), $per_page, max( 0, $page - 1 ) * $per_page ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{booked_on: string, amount_minor: string, currency: string, variable_symbol: string, counter_account: string, message: string, status: string, batch_id: string}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The number of stored payments.
	 */
	public function count(): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table( 'payments' ) ) ?? '' );
	}

	/**
	 * A table name of the current site.
	 *
	 * @param string $name The unprefixed name.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

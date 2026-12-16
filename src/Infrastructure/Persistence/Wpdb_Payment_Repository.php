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
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Order\Order;
use SkautDance\Events\Application\Payment\Parsed_Statement;
use SkautDance\Events\Application\Payment\Payable_Order;
use SkautDance\Events\Application\Payment\Payment_Ledger;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Stored_Payment;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Imported statements and payments of the current site in `sd_payment_batches` and `sd_payments` (ADR-0028).
 * The UNIQUE fingerprint makes re-imports add nothing, also when two imports run at once.
 */
final class Wpdb_Payment_Repository implements Payment_Ledger {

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

		// Parallel imports of one statement deadlock in INSERT IGNORE; one import of a site at a time (ADR-0041).
		$lock = $this->wpdb->prefix . 'sd_payment_import';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Named lock; prepared.
		if ( '1' !== $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT GET_LOCK(%s, 30)', $lock ) ) ) {
			throw new RuntimeException( 'Another import is running.' );
		}

		try {
			$this->store( $file_name, $format, $user_id, $statement, $now, $result );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Named lock; prepared.
			$this->wpdb->query( $this->wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ?? '' );
		}

		return $result;
	}

	/**
	 * Stores the batch and its payments in one transaction.
	 *
	 * @param string                                           $file_name The file name.
	 * @param string                                           $format    The format.
	 * @param int                                              $user_id   The user.
	 * @param Parsed_Statement                                 $statement The statement.
	 * @param DateTimeImmutable                                $now       The time.
	 * @param array{batch: int, imported: int, duplicate: int} $result    The counts, filled in.
	 *
	 * @throws RuntimeException If a statement fails.
	 */
	private function store( string $file_name, string $format, int $user_id, Parsed_Statement $statement, DateTimeImmutable $now, array &$result ): void {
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
	}

	/**
	 * A page of payments, newest booking first.
	 *
	 * @param int    $page         The page, from 1.
	 * @param int    $per_page     Payments per page.
	 * @param bool   $needs_review Only payments that need review.
	 * @param string $search       VS, counter-account or message text; empty for all.
	 * @param string $from         The first booking date `Y-m-d`, empty for any.
	 * @param string $to           The last booking date `Y-m-d`, empty for any.
	 *
	 * @return list<array{id: string, booked_on: string, amount_minor: string, currency: string, variable_symbol: string, counter_account: string, message: string, status: string, review_reason: string|null, note: string|null, order_symbol: string|null, order_status: string|null}>
	 */
	public function page( int $page, int $per_page, bool $needs_review = false, string $search = '', string $from = '', string $to = '' ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom tables; prepared inline with %i; the filter values are spread.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT p.id, p.booked_on, p.amount_minor, p.currency, p.variable_symbol, p.counter_account, p.message, p.status, p.review_reason, p.note, o.variable_symbol AS order_symbol, o.status AS order_status FROM %i p LEFT JOIN %i o ON o.id = p.order_id WHERE ( %d = 0 OR p.status = %s ) AND ( %s = '' OR p.variable_symbol = %s OR p.counter_account LIKE %s OR p.message LIKE %s ) AND p.booked_on BETWEEN %s AND %s ORDER BY p.booked_on DESC, p.id DESC LIMIT %d OFFSET %d", $this->table( 'payments' ), $this->table( 'orders' ), ...array_merge( $this->filters( $needs_review, $search, $from, $to ), array( $per_page, max( 0, $page - 1 ) * $per_page ) ) ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{id: string, booked_on: string, amount_minor: string, currency: string, variable_symbol: string, counter_account: string, message: string, status: string, review_reason: string|null, note: string|null, order_symbol: string|null, order_status: string|null}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The number of stored payments.
	 *
	 * @param bool   $needs_review Only payments that need review.
	 * @param string $search       VS, counter-account or message text; empty for all.
	 * @param string $from         The first booking date `Y-m-d`, empty for any.
	 * @param string $to           The last booking date `Y-m-d`, empty for any.
	 */
	public function count( bool $needs_review = false, string $search = '', string $from = '', string $to = '' ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; prepared inline with %i; the filter values are spread.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE ( %d = 0 OR p.status = %s ) AND ( %s = '' OR p.variable_symbol = %s OR p.counter_account LIKE %s OR p.message LIKE %s ) AND p.booked_on BETWEEN %s AND %s", $this->table( 'payments' ), ...$this->filters( $needs_review, $search, $from, $to ) ) ?? '' );
	}

	/**
	 * The latest imports with who made them.
	 *
	 * @param int $limit How many.
	 *
	 * @return list<array{file_name: string, format: string, rows_total: string, rows_imported: string, rows_duplicate: string, rows_skipped: string, rows_invalid: string, created_at: string, user: string|null}>
	 */
	public function batches( int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT b.file_name, b.format, b.rows_total, b.rows_imported, b.rows_duplicate, b.rows_skipped, b.rows_invalid, b.created_at, u.display_name AS user FROM %i b LEFT JOIN %i u ON u.ID = b.imported_by ORDER BY b.id DESC LIMIT %d', $this->table( 'payment_batches' ), $this->wpdb->users, $limit ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{file_name: string, format: string, rows_total: string, rows_imported: string, rows_duplicate: string, rows_skipped: string, rows_invalid: string, created_at: string, user: string|null}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The values of the list filter, in placeholder order.
	 *
	 * @param bool   $needs_review Only payments that need review.
	 * @param string $search       The search text.
	 * @param string $from         The first date.
	 * @param string $to           The last date.
	 *
	 * @return list<int|string>
	 */
	private function filters( bool $needs_review, string $search, string $from, string $to ): array {
		$like = '%' . $this->wpdb->esc_like( $search ) . '%';

		// MySQL refuses comparing a DATE with ''; open ends get the extreme dates.
		return array( $needs_review ? 1 : 0, Stored_Payment::NEEDS_REVIEW, $search, $search, $like, $like, '' === $from ? '1000-01-01' : $from, '' === $to ? '9999-12-31' : $to );
	}

	/**
	 * Payments to (re)try automatically, oldest first.
	 *
	 * @param int $limit The batch size.
	 *
	 * @return list<Stored_Payment>
	 */
	public function candidates( int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT id, amount_minor, currency, variable_symbol, status, review_reason, order_id FROM %i WHERE status = %s OR ( status = %s AND review_reason IN (%s, %s) ) ORDER BY id LIMIT %d', $this->table( 'payments' ), Stored_Payment::UNMATCHED, Stored_Payment::NEEDS_REVIEW, Payment_Matcher::UNKNOWN_SYMBOL, Payment_Matcher::PARTIAL, $limit ) ?? '', ARRAY_A );

		return array_map( self::payment( ... ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A payment.
	 *
	 * @param int $id The payment.
	 */
	public function find( int $id ): ?Stored_Payment {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT id, amount_minor, currency, variable_symbol, status, review_reason, order_id FROM %i WHERE id = %d', $this->table( 'payments' ), $id ) ?? '', ARRAY_A );

		return is_array( $row ) ? self::payment( $row ) : null;
	}

	/**
	 * The order with a variable symbol, with its total.
	 *
	 * @param string $variable_symbol The symbol.
	 */
	public function order_for_symbol( string $variable_symbol ): ?Payable_Order {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row    = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT id, event_id, status, due_at, version, total_amount, currency FROM %i WHERE variable_symbol = %s', $this->table( 'orders' ), $variable_symbol ) ?? '', ARRAY_A );
		$status = is_array( $row ) ? Order_Status::tryFrom( (string) $row['status'] ) : null;

		if ( ! is_array( $row ) || null === $status ) {
			return null;
		}

		return new Payable_Order(
			new Order( (int) $row['id'], (int) $row['event_id'], $status, new DateTimeImmutable( (string) $row['due_at'], new DateTimeZone( 'UTC' ) ), (int) $row['version'] ),
			new Money( (int) $row['total_amount'], Currency::from_code( (string) $row['currency'] ) )
		);
	}

	/**
	 * The sum in minor units of the order's partial payments other than one.
	 *
	 * @param int $order_id The order.
	 * @param int $except   The payment left out.
	 */
	public function partial_total( int $order_id, int $except ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COALESCE(SUM(amount_minor), 0) FROM %i WHERE order_id = %d AND id <> %d AND status = %s AND review_reason = %s', $this->table( 'payments' ), $order_id, $except, Stored_Payment::NEEDS_REVIEW, Payment_Matcher::PARTIAL ) ?? '' );
	}

	/**
	 * Changes a payment's status if it has not changed since it was loaded.
	 *
	 * @param Stored_Payment    $payment  The payment as loaded.
	 * @param string            $status   The new status.
	 * @param string|null       $reason   The review reason.
	 * @param int|null          $order_id The linked order.
	 * @param int|null          $actor    The user, null when automatic.
	 * @param string|null       $note     The note.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @throws Concurrent_Modification If the payment changed meanwhile.
	 */
	public function mark( Stored_Payment $payment, string $status, ?string $reason, ?int $order_id, ?int $actor, ?string $note, DateTimeImmutable $now ): void {
		$resolved = null === $actor ? null : $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$updated = $this->wpdb->query( $this->wpdb->prepare( "UPDATE %i SET status = %s, review_reason = NULLIF(%s, ''), order_id = NULLIF(%d, 0), resolved_by = NULLIF(%d, 0), resolved_at = NULLIF(%s, ''), note = NULLIF(%s, '') WHERE id = %d AND status = %s AND COALESCE(review_reason, '') = %s", $this->table( 'payments' ), $status, (string) $reason, (int) $order_id, (int) $actor, (string) $resolved, null === $note ? '' : mb_substr( $note, 0, 500 ), $payment->id, $payment->status, (string) $payment->reason ) ?? '' );

		if ( 1 !== $updated ) {
			throw new Concurrent_Modification( 'The payment was changed in the meantime.' );
		}
	}

	/**
	 * Marks the order's partial payments as matched.
	 *
	 * @param int $order_id The order.
	 *
	 * @throws RuntimeException If the statement fails.
	 */
	public function match_partials( int $order_id ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		if ( false === $this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET status = %s, review_reason = NULL WHERE order_id = %d AND status = %s AND review_reason = %s', $this->table( 'payments' ), Stored_Payment::MATCHED, $order_id, Stored_Payment::NEEDS_REVIEW, Payment_Matcher::PARTIAL ) ?? '' ) ) {
			throw new RuntimeException( 'The partial payments could not be updated.' );
		}
	}

	/**
	 * A payment from a row.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function payment( array $row ): Stored_Payment {
		return new Stored_Payment(
			(int) $row['id'],
			new Money( (int) $row['amount_minor'], Currency::from_code( (string) $row['currency'] ) ),
			(string) $row['variable_symbol'],
			(string) $row['status'],
			null === $row['review_reason'] ? null : (string) $row['review_reason'],
			null === $row['order_id'] ? null : (int) $row['order_id']
		);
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

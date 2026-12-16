<?php
/**
 * Contains the Wpdb_Order_Anonymizer class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Removes the personal data of orders of the current site and keeps the financial records (requirement 12, ADR-0039).
 */
final class Wpdb_Order_Anonymizer {

	public const DONE = 'done';

	public const ALREADY = 'already';

	public const UNRESOLVED = 'unresolved';

	public const NOT_FOUND = 'not_found';

	/**
	 * What an anonymized buyer is called in the stored last name.
	 */
	public const PLACEHOLDER = 'anonymized';

	/**
	 * Constructs the anonymizer.
	 *
	 * @param wpdb        $wpdb        The database.
	 * @param Transaction $transaction The transaction.
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction ) {}

	/**
	 * Anonymizes one order, irreversibly, unless a payment of it waits for review.
	 *
	 * @param int               $order_id The order.
	 * @param int               $actor    The user.
	 * @param DateTimeImmutable $now      The time.
	 *
	 * @return string One of the constants.
	 */
	public function anonymize( int $order_id, int $actor, DateTimeImmutable $now ): string {
		$result = self::NOT_FOUND;

		$this->transaction->run(
			function () use ( $order_id, $actor, $now, &$result ): void {
				$result = $this->locked( $order_id, $actor, self::utc( $now ) );
			}
		);

		return $result;
	}

	/**
	 * Anonymizes every order of an event that can be.
	 *
	 * @param int               $event_id The event.
	 * @param int               $actor    The user.
	 * @param DateTimeImmutable $now      The time.
	 *
	 * @return array{done: int, skipped: list<string>} The count and the variable symbols left for review.
	 */
	public function event( int $event_id, int $actor, DateTimeImmutable $now ): array {
		$done    = 0;
		$skipped = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table.
		foreach ( $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT id, variable_symbol FROM %i WHERE event_id = %d AND anonymized_at IS NULL ORDER BY id', $this->table( 'orders' ), $event_id ), ARRAY_A ) ?? array() as $row ) {
			$result = $this->anonymize( (int) $row['id'], $actor, $now );

			if ( self::DONE === $result ) {
				++$done;
			} elseif ( self::UNRESOLVED === $result ) {
				$skipped[] = (string) $row['variable_symbol'];
			}
		}

		return array(
			'done'    => $done,
			'skipped' => $skipped,
		);
	}

	/**
	 * The orders of a customer, for the WordPress personal data tools.
	 *
	 * @param string $email The email.
	 * @param int    $page  The page, from 1.
	 * @param int    $size  The page size.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function by_email( string $email, int $page, int $size ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT o.id, o.variable_symbol, o.status, o.first_name, o.last_name, o.email, o.phone, o.created_at, e.name AS event FROM %i o LEFT JOIN %i e ON e.id = o.event_id WHERE o.email = %s AND o.anonymized_at IS NULL ORDER BY o.id LIMIT %d OFFSET %d', $this->table( 'orders' ), $this->table( 'events' ), $email, $size, ( max( 1, $page ) - 1 ) * $size ), ARRAY_A );

		return array_map( static fn ( array $row ): array => array_map( static fn ( mixed $value ): ?string => null === $value ? null : (string) $value, $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The attendee names of an order.
	 *
	 * @param int $order_id The order.
	 *
	 * @return list<string>
	 */
	public function attendees( int $order_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table.
		return array_map( 'strval', $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT attendee_name FROM %i WHERE order_id = %d AND attendee_name IS NOT NULL AND attendee_name <> %s ORDER BY id', $this->table( 'order_items' ), $order_id, '' ) ) );
	}

	/**
	 * Anonymizes an order inside the transaction.
	 *
	 * @param int    $order_id The order.
	 * @param int    $actor    The user.
	 * @param string $now      The time as stored.
	 */
	private function locked( int $order_id, int $actor, string $now ): string {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables.
		$order = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT id, variable_symbol, status, anonymized_at FROM %i WHERE id = %d FOR UPDATE', $this->table( 'orders' ), $order_id ), ARRAY_A );

		if ( ! is_array( $order ) ) {
			return self::NOT_FOUND;
		}

		if ( null !== $order['anonymized_at'] ) {
			return self::ALREADY;
		}

		// A payment waiting for review may still need the buyer to be contacted (requirement 12).
		if ( 0 < (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND ( order_id = %d OR variable_symbol = %s )', $this->table( 'payments' ), 'needs_review', $order_id, $order['variable_symbol'] ) ) ) {
			return self::UNRESOLVED;
		}

		$this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET first_name = %s, last_name = %s, email = %s, phone = %s, anonymized_at = %s, version = version + 1 WHERE id = %d', $this->table( 'orders' ), '', self::PLACEHOLDER, '', '', $now, $order_id ) ?? '' );
		$this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET attendee_name = NULL WHERE order_id = %d', $this->table( 'order_items' ), $order_id ) ?? '' );
		// Queued emails would go nowhere now; errors may quote the address.
		$this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET status = %s WHERE order_id = %d AND status = %s', $this->table( 'email_queue' ), 'cancelled', $order_id, 'pending' ) ?? '' );
		$this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET last_error = NULL WHERE order_id = %d', $this->table( 'email_queue' ), $order_id ) ?? '' );
		$this->wpdb->insert(
			$this->table( 'order_history' ),
			array(
				'order_id'    => $order_id,
				'from_status' => $order['status'],
				'to_status'   => $order['status'],
				'actor'       => $actor,
				'reason'      => 'anonymized',
				'note'        => null,
				'created_at'  => $now,
			)
		);
		// phpcs:enable

		return self::DONE;
	}

	/**
	 * A time as stored.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private static function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A table of the current site.
	 *
	 * @param string $name The short name.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

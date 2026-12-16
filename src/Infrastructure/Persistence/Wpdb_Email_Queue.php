<?php
/**
 * Contains the Wpdb_Email_Queue class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Email\Queued_Email;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Payment\Variable_Symbol;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * The email queue of the current site in `sd_email_queue`, which is also the delivery log: it keeps the type,
 * attempts and a short error, never the content or address (ADR-0027).
 */
final class Wpdb_Email_Queue {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Whether this request queued an email, so it can be sent before the request ends.
	 *
	 * @var bool
	 */
	private bool $queued = false;

	/**
	 * Constructs the queue.
	 *
	 * @param wpdb $wpdb The database.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * Queues an email of an order once; a second request for the same type is ignored. Plain statement, so it
	 * joins the caller's transaction.
	 *
	 * @param int               $order_id The order.
	 * @param Email_Type        $type     The email.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @throws RuntimeException If the statement fails.
	 */
	public function enqueue( int $order_id, Email_Type $type, DateTimeImmutable $now ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$result = $this->wpdb->query( $this->wpdb->prepare( 'INSERT IGNORE INTO %i (order_id, type, status, attempts, next_attempt_at, created_at) VALUES (%d, %s, %s, 0, %s, %s)', $this->table( 'email_queue' ), $order_id, $type->value, 'pending', $this->utc( $now ), $this->utc( $now ) ) ?? '' );

		if ( false === $result ) {
			throw new RuntimeException( 'The email could not be queued.' );
		}

		$this->queued = true;
	}

	/**
	 * Sends an already queued email again: back to pending with no attempts.
	 *
	 * @param int               $order_id The order.
	 * @param Email_Type        $type     The email.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return bool Whether the order had that email.
	 */
	public function resend( int $order_id, Email_Type $type, DateTimeImmutable $now ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$updated = (int) $this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET status = %s, attempts = 0, next_attempt_at = %s, last_error = NULL, sent_at = NULL WHERE order_id = %d AND type = %s', $this->table( 'email_queue' ), 'pending', $this->utc( $now ), $order_id, $type->value ) ?? '' );

		$this->queued = $this->queued || $updated > 0;

		return $updated > 0;
	}

	/**
	 * Queues a reminder for Pending Payment orders due within a day that have none yet.
	 *
	 * @param DateTimeImmutable $now   The current time.
	 * @param DateTimeImmutable $until Orders due before this get a reminder.
	 *
	 * @return int The number of reminders queued.
	 */
	public function queue_reminders( DateTimeImmutable $now, DateTimeImmutable $until ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$queued = (int) $this->wpdb->query( $this->wpdb->prepare( 'INSERT IGNORE INTO %i (order_id, type, status, attempts, next_attempt_at, created_at) SELECT id, %s, %s, 0, %s, %s FROM %i WHERE status = %s AND due_at > %s AND due_at <= %s AND anonymized_at IS NULL', $this->table( 'email_queue' ), Email_Type::Payment_Reminder->value, 'pending', $this->utc( $now ), $this->utc( $now ), $this->table( 'orders' ), Order_Status::Pending_Payment->value, $this->utc( $now ), $this->utc( $until ) ) ?? '' );

		$this->queued = $this->queued || $queued > 0;

		return $queued;
	}

	/**
	 * Whether this request queued an email.
	 */
	public function has_queued(): bool {
		return $this->queued;
	}

	/**
	 * Emails due to be sent, oldest first, with their orders.
	 *
	 * @param DateTimeImmutable $now   The current time.
	 * @param int               $limit The batch size.
	 *
	 * @return list<Queued_Email>
	 */
	public function due( DateTimeImmutable $now, int $limit ): array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				'SELECT q.id, q.type, q.attempts, o.id AS order_id, o.variable_symbol, o.status, o.total_amount, o.currency, o.due_at,
					o.first_name, o.last_name, o.email, e.name AS event
				FROM %i q JOIN %i o ON o.id = q.order_id JOIN %i e ON e.id = o.event_id
				WHERE q.status = %s AND q.next_attempt_at <= %s ORDER BY q.next_attempt_at, q.id LIMIT %d',
				$this->table( 'email_queue' ),
				$this->table( 'orders' ),
				$this->table( 'events' ),
				'pending',
				$this->utc( $now ),
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return array_map( self::email( ... ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Records a delivered (or no longer needed) email.
	 *
	 * @param int               $id     The queue row.
	 * @param DateTimeImmutable $now    The current time.
	 * @param string            $status `sent` or `skipped`.
	 */
	public function finish( int $id, DateTimeImmutable $now, string $status = 'sent' ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$this->wpdb->update(
			$this->table( 'email_queue' ),
			array(
				'status'  => $status,
				'sent_at' => $this->utc( $now ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Records a failed attempt: retried at the given time, or failed for good.
	 *
	 * @param Queued_Email       $email The email.
	 * @param ?DateTimeImmutable $retry When to try again; null to give up.
	 * @param string             $error A short error without personal data.
	 */
	public function fail( Queued_Email $email, ?DateTimeImmutable $retry, string $error ): void {
		$values = array(
			'status'     => null === $retry ? 'failed' : 'pending',
			'attempts'   => $email->attempts + 1,
			'last_error' => mb_substr( $error, 0, 200 ),
		);

		if ( null !== $retry ) {
			$values['next_attempt_at'] = $this->utc( $retry );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$this->wpdb->update( $this->table( 'email_queue' ), $values, array( 'id' => $email->id ), null, array( '%d' ) );
	}

	/**
	 * A queued email from a row.
	 *
	 * @param array<mixed> $row The row.
	 *
	 * @throws RuntimeException If the row is corrupt.
	 */
	private static function email( array $row ): Queued_Email {
		$text   = static fn( string $key ): string => is_string( $row[ $key ] ?? null ) ? $row[ $key ] : '';
		$type   = Email_Type::tryFrom( $text( 'type' ) );
		$status = Order_Status::tryFrom( $text( 'status' ) );
		$due_at = DateTimeImmutable::createFromFormat( self::FORMAT, $text( 'due_at' ), new DateTimeZone( 'UTC' ) );

		if ( null === $type || null === $status || false === $due_at ) {
			throw new RuntimeException( 'Corrupt email queue row.' );
		}

		$order = new Placed_Order( (int) $text( 'order_id' ), Variable_Symbol::from_string( $text( 'variable_symbol' ) ), $status, new Money( (int) $text( 'total_amount' ), Currency::from_code( $text( 'currency' ) ) ), $due_at );

		return new Queued_Email( (int) $text( 'id' ), $type, (int) $text( 'attempts' ), $order, $text( 'first_name' ), $text( 'last_name' ), $text( 'email' ), $text( 'event' ) );
	}

	/**
	 * A time as a UTC database string.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::FORMAT );
	}

	/**
	 * A table name of the current site.
	 *
	 * @param string $name The table without prefixes.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

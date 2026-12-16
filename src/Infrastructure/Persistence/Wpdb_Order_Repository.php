<?php
/**
 * Contains the Wpdb_Order_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Order\Order;
use SkautDance\Events\Application\Order\Order_Change;
use SkautDance\Events\Application\Order\Order_Repository;
use SkautDance\Events\Application\Order\Order_Ticket;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Payment\Variable_Symbol;
use SkautDance\Events\Domain\Reservation\Reservation;
use SkautDance\Events\Domain\Reservation\Reservation_Item;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Orders in `sd_orders`, `sd_order_items`, `sd_sold_seats` and `sd_variable_symbols` of the current site
 * (ADR-0024), and their history in `sd_order_history` (ADR-0025). Checkout is one transaction of plain statements: a nested transaction would commit the outer one.
 */
final class Wpdb_Order_Repository implements Order_Repository {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb              $wpdb        The database.
	 * @param Transaction       $transaction The transaction runner.
	 * @param ?Wpdb_Email_Queue $emails      Queues the customer emails in the same transaction (ADR-0027).
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction, private readonly ?Wpdb_Email_Queue $emails = null ) {}

	/**
	 * Turns a reservation into a Pending Payment order in one transaction.
	 *
	 * @param Reservation        $reservation The reservation, still active.
	 * @param Customer           $customer    The buyer.
	 * @param list<Order_Ticket> $tickets     The tickets, priced by the server.
	 * @param Money              $total       Their sum.
	 * @param DateTimeImmutable  $due_at      The payment deadline.
	 * @param DateTimeImmutable  $now         The current time; also the consent time.
	 *
	 * The helpers throw Not_Found when the reservation has expired, Seat_Taken when a seat was lost and
	 * RuntimeException when a statement fails; the transaction rolls everything back.
	 *
	 * @throws RuntimeException If the transaction ended without an order.
	 */
	public function place( Reservation $reservation, Customer $customer, array $tickets, Money $total, DateTimeImmutable $due_at, DateTimeImmutable $now ): Placed_Order {
		$placed = null;

		$this->transaction->run(
			function () use ( $reservation, $customer, $tickets, $total, $due_at, $now, &$placed ): void {
				$seats = array_values( array_filter( array_map( static fn( Order_Ticket $ticket ): ?string => $ticket->seat_key, $tickets ) ) );

				$this->lock( $reservation, $seats, $now );

				$symbol = $this->next_symbol( (int) $now->setTimezone( wp_timezone() )->format( 'Y' ) );
				$id     = $this->insert_order( $reservation, $customer, $symbol, $total, $due_at, $now );

				$this->insert_history( $id, null, new Order_Change( Order_Status::Pending_Payment, $due_at, null, Order_Change::CHECKOUT ), $now );
				$this->emails?->enqueue( $id, Email_Type::Order_Created, $now );

				foreach ( $tickets as $ticket ) {
					$this->insert_item( $id, $reservation, $ticket );
				}

				// Sold before the holds go, so a reservation that holds a seat right after sees the sale.
				$this->sell( $reservation, $id, $seats );
				$this->delete_reservation( $reservation );

				$placed = new Placed_Order( $id, $symbol, Order_Status::Pending_Payment, $total, $due_at );
			}
		);

		return $placed ?? throw new RuntimeException( 'The order was not placed.' );
	}

	/**
	 * An order of the current site.
	 *
	 * @param int $id The order id.
	 */
	public function find( int $id ): ?Order {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT id, event_id, status, due_at, version FROM %i WHERE id = %d', $this->table( 'orders' ), $id ), ARRAY_A );

		return is_array( $row ) ? self::order( $row ) : null;
	}

	/**
	 * Saves a status change with its history row in one transaction; a cancelled order releases its seats.
	 *
	 * @param Order                   $order  The order as loaded.
	 * @param Order_Change            $change The change.
	 * @param DateTimeImmutable       $now    The current time.
	 * @param (callable(): void)|null $within More statements in the same transaction.
	 *
	 * The helpers throw Concurrent_Modification when the version is stale and RuntimeException when a
	 * statement fails; the transaction rolls everything back.
	 */
	public function change( Order $order, Order_Change $change, DateTimeImmutable $now, ?callable $within = null ): void {
		$this->transaction->run(
			function () use ( $order, $change, $now, $within ): void {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
				$updated = $this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET status = %s, due_at = %s, version = version + 1 WHERE id = %d AND version = %d', $this->table( 'orders' ), $change->target->value, $this->utc( $change->due_at ), $order->id, $order->version ) ?? '' );

				if ( 1 !== $updated ) {
					throw new Concurrent_Modification( 'The order was changed in the meantime.' );
				}

				$this->insert_history( $order->id, $order->status, $change, $now );

				$email = $order->status === $change->target ? null : Email_Type::for_status( $change->target );

				if ( null !== $email ) {
					$this->emails?->enqueue( $order->id, $email, $now );
				}

				if ( Order_Status::Cancelled === $change->target ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
					if ( false === $this->wpdb->delete( $this->table( 'sold_seats' ), array( 'order_id' => $order->id ), array( '%d' ) ) ) {
						throw new RuntimeException( 'The seats could not be released.' );
					}
				}

				if ( null !== $within ) {
					$within();
				}
			}
		);
	}

	/**
	 * Replaces the buyer contact and attendee names; plain statements, run inside change().
	 *
	 * @param int                     $order_id  The order.
	 * @param Customer|null           $customer  The new contact, null to keep it.
	 * @param array<int, string|null> $attendees Attendee name by order item id; null clears it.
	 *
	 * @throws RuntimeException If a statement fails.
	 */
	public function update_details( int $order_id, ?Customer $customer, array $attendees ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		if ( null !== $customer && false === $this->wpdb->query( $this->wpdb->prepare( 'UPDATE %i SET first_name = %s, last_name = %s, email = %s, phone = %s WHERE id = %d', $this->table( 'orders' ), $customer->first_name, $customer->last_name, $customer->email, $customer->phone, $order_id ) ?? '' ) ) {
			throw new RuntimeException( 'The contact could not be saved.' );
		}

		foreach ( $attendees as $item => $name ) {
			if ( false === $this->wpdb->query( $this->wpdb->prepare( "UPDATE %i SET attendee_name = NULLIF(%s, '') WHERE id = %d AND order_id = %d", $this->table( 'order_items' ), (string) $name, $item, $order_id ) ?? '' ) ) {
				throw new RuntimeException( 'An attendee name could not be saved.' );
			}
		}
		// phpcs:enable
	}

	/**
	 * Unpaid orders the expiry job must move, oldest deadline first.
	 *
	 * @param DateTimeImmutable $now          The current time.
	 * @param DateTimeImmutable $grace_cutoff Overdue orders due at or before this are past the grace period.
	 * @param int               $limit        The batch size.
	 *
	 * @return list<Order>
	 */
	public function expiring( DateTimeImmutable $now, DateTimeImmutable $grace_cutoff, int $limit ): array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				'SELECT o.id, o.event_id, o.status, o.due_at, o.version FROM %i o JOIN %i e ON e.id = o.event_id
				WHERE ( o.status = %s AND o.due_at <= %s ) OR ( o.status = %s AND o.due_at <= %s AND e.auto_cancel_unpaid = 1 )
				ORDER BY o.due_at, o.id LIMIT %d',
				$this->table( 'orders' ),
				$this->table( 'events' ),
				Order_Status::Pending_Payment->value,
				$this->utc( $now ),
				Order_Status::Overdue->value,
				$this->utc( $grace_cutoff ),
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return array_map( self::order( ... ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Stores one row of the order history.
	 *
	 * @param int               $order_id The order.
	 * @param ?Order_Status     $from     The previous status; null for a new order.
	 * @param Order_Change      $change   The change.
	 * @param DateTimeImmutable $now  The current time.
	 *
	 * @throws RuntimeException If it cannot be stored.
	 */
	private function insert_history( int $order_id, ?Order_Status $from, Order_Change $change, DateTimeImmutable $now ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table( 'order_history' ),
			array(
				'order_id'    => $order_id,
				'from_status' => $from?->value,
				'to_status'   => $change->target->value,
				'actor'       => $change->actor,
				'reason'      => $change->reason,
				'note'        => $change->note,
				'created_at'  => $this->utc( $now ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The order history could not be stored.' );
		}
	}

	/**
	 * An order from a database row.
	 *
	 * @param array<mixed> $row The row.
	 *
	 * @throws RuntimeException If the row is corrupt.
	 */
	private static function order( array $row ): Order {
		$status = Order_Status::tryFrom( is_string( $row['status'] ?? null ) ? $row['status'] : '' );
		$due_at = DateTimeImmutable::createFromFormat( self::FORMAT, is_string( $row['due_at'] ?? null ) ? $row['due_at'] : '', new DateTimeZone( 'UTC' ) );

		if ( null === $status || false === $due_at ) {
			throw new RuntimeException( 'Corrupt order row.' );
		}

		return new Order( (int) $row['id'], (int) $row['event_id'], $status, $due_at, (int) $row['version'] );
	}

	/**
	 * Locks the reservation and its holds and checks that it still holds every seat.
	 *
	 * @param Reservation       $reservation The reservation.
	 * @param list<string>      $seats       The seats of the tickets.
	 * @param DateTimeImmutable $now         The current time.
	 *
	 * @throws Not_Found  If the reservation has expired.
	 * @throws Seat_Taken If a hold is missing.
	 */
	private function lock( Reservation $reservation, array $seats, DateTimeImmutable $now ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		if ( null === $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i WHERE id = %d AND expires_at > %s FOR UPDATE', $this->table( 'reservations' ), $reservation->id, $this->utc( $now ) ) ) ) {
			throw new Not_Found();
		}

		$held = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT seat_key FROM %i WHERE reservation_id = %d FOR UPDATE', $this->table( 'seat_holds' ), $reservation->id ) );
		// phpcs:enable

		if ( array() !== array_diff( $seats, array_map( 'strval', $held ) ) ) {
			throw new Seat_Taken();
		}

		// The items as they are now, locked: one removed or changed after the snapshot must not be sold (ADR-0038).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows    = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT id, quantity FROM %i WHERE reservation_id = %d FOR UPDATE', $this->table( 'reservation_items' ), $reservation->id ), ARRAY_A );
		$current = array_map( static fn( array $row ): string => $row['id'] . ':' . $row['quantity'], is_array( $rows ) ? $rows : array() );
		$wanted  = array_map( static fn( Reservation_Item $item ): string => $item->id . ':' . $item->quantity, $reservation->items );
		sort( $current );
		sort( $wanted );

		if ( $current !== $wanted ) {
			throw new Seat_Taken();
		}
	}

	/**
	 * The next variable symbol of the site and year, in one atomic statement; a rollback leaves no gap.
	 *
	 * @param int $year The year in the site timezone (ADR-0005).
	 *
	 * Variable_Symbol throws a Domain_Exception past 999 999 orders a year.
	 *
	 * @throws RuntimeException If the sequence cannot be advanced.
	 */
	private function next_symbol( int $year ): Variable_Symbol {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$sql      = $this->wpdb->prepare( 'INSERT INTO %i (year, last) VALUES (%d, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last = LAST_INSERT_ID(last + 1)', $this->table( 'variable_symbols' ), $year );
		$advanced = null === $sql ? false : $this->wpdb->query( $sql );
		$sequence = (int) $this->wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		// phpcs:enable

		if ( false === $advanced || $sequence < 1 ) {
			throw new RuntimeException( 'The variable symbol sequence could not be advanced.' );
		}

		return Variable_Symbol::from_parts( $year, $sequence );
	}

	/**
	 * Stores the order row.
	 *
	 * @param Reservation       $reservation The reservation.
	 * @param Customer          $customer    The buyer.
	 * @param Variable_Symbol   $symbol      The variable symbol.
	 * @param Money             $total       The total.
	 * @param DateTimeImmutable $due_at      The payment deadline.
	 * @param DateTimeImmutable $now         The current time.
	 *
	 * @throws RuntimeException If it cannot be stored.
	 */
	private function insert_order( Reservation $reservation, Customer $customer, Variable_Symbol $symbol, Money $total, DateTimeImmutable $due_at, DateTimeImmutable $now ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table( 'orders' ),
			array(
				'event_id'        => $reservation->event_id->value(),
				'variable_symbol' => (string) $symbol,
				'status'          => Order_Status::Pending_Payment->value,
				'first_name'      => $customer->first_name,
				'last_name'       => $customer->last_name,
				'email'           => $customer->email,
				'phone'           => $customer->phone,
				'total_amount'    => $total->minor_amount(),
				'currency'        => $total->currency()->code(),
				'due_at'          => $this->utc( $due_at ),
				'consented_at'    => $this->utc( $now ),
				'created_at'      => $this->utc( $now ),
				'version'         => 1,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d' )
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The order could not be stored.' );
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Stores one ticket with its price and type name (history).
	 *
	 * @param int          $order_id    The order.
	 * @param Reservation  $reservation The reservation.
	 * @param Order_Ticket $ticket      The ticket.
	 *
	 * @throws RuntimeException If it cannot be stored.
	 */
	private function insert_item( int $order_id, Reservation $reservation, Order_Ticket $ticket ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table( 'order_items' ),
			array(
				'order_id'       => $order_id,
				'event_id'       => $reservation->event_id->value(),
				'ticket_type_id' => $ticket->ticket_type_id,
				'type_name'      => $ticket->type_name,
				'seat_key'       => $ticket->seat_key,
				'table_id'       => $ticket->table_id,
				'whole_table'    => null === $ticket->table_id ? 0 : 1,
				'unit_amount'    => $ticket->price->minor_amount(),
				'currency'       => $ticket->price->currency()->code(),
				'attendee_name'  => $ticket->attendee_name,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The order item could not be stored.' );
		}
	}

	/**
	 * Marks the seats sold in one statement; the primary key refuses a seat sold twice.
	 *
	 * @param Reservation  $reservation The reservation.
	 * @param int          $order_id    The order.
	 * @param list<string> $seats       The seats.
	 *
	 * @throws RuntimeException If the statement fails.
	 * @throws Seat_Taken       If a seat is already sold.
	 */
	private function sell( Reservation $reservation, int $order_id, array $seats ): void {
		if ( array() === $seats ) {
			return;
		}

		$values = array( $this->table( 'sold_seats' ) );

		foreach ( $seats as $seat ) {
			array_push( $values, $reservation->event_id->value(), $seat, $order_id );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders are interpolated; one value per placeholder.
		$sql = $this->wpdb->prepare( 'INSERT IGNORE INTO %i (event_id, seat_key, order_id) VALUES ' . implode( ', ', array_fill( 0, count( $seats ), '(%d, %s, %d)' ) ), $values );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$inserted = null === $sql ? false : $this->wpdb->query( $sql );

		if ( false === $inserted ) {
			throw new RuntimeException( 'The seats could not be sold.' );
		}

		if ( count( $seats ) !== $inserted ) {
			throw new Seat_Taken();
		}
	}

	/**
	 * Deletes the reservation, its items and holds.
	 *
	 * @param Reservation $reservation The reservation.
	 *
	 * @throws RuntimeException If a row cannot be deleted.
	 */
	private function delete_reservation( Reservation $reservation ): void {
		$tables = array(
			'seat_holds'        => 'reservation_id',
			'reservation_items' => 'reservation_id',
			'reservations'      => 'id',
		);

		foreach ( $tables as $table => $column ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			if ( false === $this->wpdb->delete( $this->table( $table ), array( $column => $reservation->id ), array( '%d' ) ) ) {
				throw new RuntimeException( 'The reservation could not be deleted.' );
			}
		}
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

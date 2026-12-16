<?php
/**
 * Contains the Wpdb_Reservation_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Reservation\Reservation_Repository;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Domain\Reservation\Reservation;
use SkautDance\Events\Domain\Reservation\Reservation_Item;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Reservations in `sd_reservations`, `sd_reservation_items` and `sd_seat_holds` of the current site (ADR-0022).
 * The primary key (event, seat) of the holds makes a double hold impossible; limits are checked with rows locked.
 */
final class Wpdb_Reservation_Repository implements Reservation_Repository {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb        $wpdb        The database.
	 * @param Transaction $transaction The transaction runner.
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction ) {}

	/**
	 * Stores a new, empty reservation.
	 *
	 * @param Event_Id          $event_id   The event.
	 * @param string            $token_hash The SHA-256 hash of the token.
	 * @param DateTimeImmutable $expires_at When it expires.
	 * @param DateTimeImmutable $now        The current time.
	 *
	 * @throws RuntimeException If it cannot be stored.
	 */
	public function create( Event_Id $event_id, string $token_hash, DateTimeImmutable $expires_at, DateTimeImmutable $now ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table( 'reservations' ),
			array(
				'event_id'   => $event_id->value(),
				'token_hash' => $token_hash,
				'expires_at' => $this->utc( $expires_at ),
				'created_at' => $this->utc( $now ),
			),
			array( '%d', '%s', '%s', '%s' )
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The reservation could not be stored.' );
		}
	}

	/**
	 * The reservation with this token hash, unless it has expired.
	 *
	 * @param string            $token_hash The hash.
	 * @param DateTimeImmutable $now        The current time.
	 */
	public function find( string $token_hash, DateTimeImmutable $now ): ?Reservation {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s AND expires_at > %s', $this->table( 'reservations' ), $token_hash, $this->utc( $now ) ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return null;
		}

		$id = (int) $this->string( $row, 'id' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$item_rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i WHERE reservation_id = %d ORDER BY id ASC', $this->table( 'reservation_items' ), $id ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$hold_rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT item_id, seat_key FROM %i WHERE reservation_id = %d', $this->table( 'seat_holds' ), $id ), ARRAY_A );
		$seats     = array();

		foreach ( is_array( $hold_rows ) ? $hold_rows : array() as $hold ) {
			$seats[ (int) $this->string( $hold, 'item_id' ) ][] = $this->string( $hold, 'seat_key' );
		}

		$items = array();

		foreach ( is_array( $item_rows ) ? $item_rows : array() as $item ) {
			$item_id = (int) $this->string( $item, 'id' );
			$keys    = $seats[ $item_id ] ?? array();
			natsort( $keys );
			$items[] = new Reservation_Item(
				$item_id,
				(int) $this->string( $item, 'ticket_type_id' ),
				null === ( $item['object_id'] ?? null ) ? null : $this->string( $item, 'object_id' ),
				'1' === $this->string( $item, 'whole_table' ),
				(int) $this->string( $item, 'quantity' ),
				array_values( $keys )
			);
		}

		return new Reservation( $id, new Event_Id( (int) $this->string( $row, 'event_id' ) ), $this->from_utc( $this->string( $row, 'expires_at' ) ), $items );
	}

	/**
	 * Adds an item and holds its seats, all or nothing, after checking the limits with the rows locked. A whole table
	 * replaces the single seats of that table the reservation already holds.
	 *
	 * @param Reservation       $reservation    The reservation.
	 * @param int               $ticket_type_id The ticket type.
	 * @param string|null       $object_id      The seat key or the table's object ID; null for standing tickets.
	 * @param bool              $whole_table    Whether the item is a whole table.
	 * @param list<string>      $seats          The seats to hold; empty for standing tickets.
	 * @param int               $quantity       The number of tickets.
	 * @param int               $max_tickets    The most tickets the reservation may hold.
	 * @param int|null          $capacity       The capacity of a standing type; null for seats.
	 * @param DateTimeImmutable $now            The current time.
	 *
	 * @throws Not_Found           If the reservation has expired.
	 * @throws Invalid_Reservation If the limit or the capacity would be exceeded.
	 * @throws Seat_Taken          If another reservation holds one of the seats.
	 */
	public function add_item( Reservation $reservation, int $ticket_type_id, ?string $object_id, bool $whole_table, array $seats, int $quantity, int $max_tickets, ?int $capacity, DateTimeImmutable $now ): void {
		$this->transaction->run(
			function () use ( $reservation, $ticket_type_id, $object_id, $whole_table, $seats, $quantity, $max_tickets, $capacity, $now ): void {
				$this->lock( $reservation, $now );

				if ( $whole_table ) {
					$this->release_own_seats( $reservation, $seats );
				}

				$this->check_limits( $reservation, $ticket_type_id, $quantity, $max_tickets, $capacity, $now );

				if ( array() !== $seats ) {
					$this->delete_expired_holds( $reservation, $seats, $now );
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
				$inserted = $this->wpdb->insert(
					$this->table( 'reservation_items' ),
					array(
						'reservation_id' => $reservation->id,
						'event_id'       => $reservation->event_id->value(),
						'ticket_type_id' => $ticket_type_id,
						'object_id'      => $object_id,
						'whole_table'    => $whole_table ? 1 : 0,
						'quantity'       => $quantity,
					),
					array( '%d', '%d', '%d', '%s', '%d', '%d' )
				);

				if ( 1 !== $inserted ) {
					throw new RuntimeException( 'The reservation item could not be stored.' );
				}

				if ( array() !== $seats ) {
					$this->insert_holds( $reservation, (int) $this->wpdb->insert_id, $seats );
					$this->refuse_sold( $reservation, $seats );
				}
			}
		);
	}

	/**
	 * Removes an item and releases its seats.
	 *
	 * @param Reservation $reservation The reservation.
	 * @param int         $item_id     The item.
	 *
	 * @return bool Whether the reservation had the item.
	 */
	public function remove_item( Reservation $reservation, int $item_id ): bool {
		$removed = false;

		$this->transaction->run(
			function () use ( $reservation, $item_id, &$removed ): void {
				$where = array(
					'reservation_id' => $reservation->id,
				);
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
				$removed = 1 === $this->wpdb->delete( $this->table( 'reservation_items' ), $where + array( 'id' => $item_id ), array( '%d', '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
				$this->wpdb->delete( $this->table( 'seat_holds' ), $where + array( 'item_id' => $item_id ), array( '%d', '%d' ) );
			}
		);

		return $removed;
	}

	/**
	 * Deletes a reservation and releases everything it holds.
	 *
	 * @param Reservation $reservation The reservation.
	 */
	public function delete( Reservation $reservation ): void {
		$this->transaction->run(
			function () use ( $reservation ): void {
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
		);
	}

	/**
	 * Deletes expired reservations, their items and holds.
	 *
	 * @param DateTimeImmutable $now The current time.
	 *
	 * @return int The number of deleted reservations.
	 */
	public function delete_expired( DateTimeImmutable $now ): int {
		$time         = $this->utc( $now );
		$reservations = $this->table( 'reservations' );
		$deleted      = 0;

		// One transaction: a checkout must not see a reservation whose items are already gone (load test, ADR-0041).
		$this->transaction->run(
			function () use ( $time, $reservations, &$deleted ): void {
				$this->query( $this->wpdb->prepare( 'DELETE FROM %i WHERE expires_at <= %s', $this->table( 'seat_holds' ), $time ) );
				$this->query( $this->wpdb->prepare( 'DELETE i FROM %i i JOIN %i r ON r.id = i.reservation_id WHERE r.expires_at <= %s', $this->table( 'reservation_items' ), $reservations, $time ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
				$deleted = (int) $this->wpdb->query( (string) $this->wpdb->prepare( 'DELETE FROM %i WHERE expires_at <= %s', $reservations, $time ) );
			}
		);

		return $deleted;
	}

	/**
	 * The keys of seats held by reservations that have not expired.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return list<string>
	 */
	public function held_seats( Event_Id $event_id, DateTimeImmutable $now ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$keys = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT seat_key FROM %i WHERE event_id = %d AND expires_at > %s', $this->table( 'seat_holds' ), $event_id->value(), $this->utc( $now ) ) );

		return array_map( 'strval', $keys );
	}

	/**
	 * Standing tickets held by reservations that have not expired.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return array<int, int> Ticket type ID => held tickets.
	 */
	public function held_standing( Event_Id $event_id, DateTimeImmutable $now ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT i.ticket_type_id, SUM(i.quantity) AS held FROM %i i JOIN %i r ON r.id = i.reservation_id WHERE i.event_id = %d AND i.object_id IS NULL AND r.expires_at > %s GROUP BY i.ticket_type_id', $this->table( 'reservation_items' ), $this->table( 'reservations' ), $event_id->value(), $this->utc( $now ) ), ARRAY_A );
		$held = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$held[ (int) $this->string( $row, 'ticket_type_id' ) ] = (int) $this->string( $row, 'held' );
		}

		return $held;
	}

	/**
	 * The keys of sold seats.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<string>
	 */
	public function sold_seats( Event_Id $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$keys = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT seat_key FROM %i WHERE event_id = %d', $this->table( 'sold_seats' ), $event_id->value() ) );

		return array_map( 'strval', $keys );
	}

	/**
	 * Sold standing tickets of orders that are not cancelled.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return array<int, int> Ticket type ID => sold tickets.
	 */
	public function sold_standing( Event_Id $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT i.ticket_type_id, COUNT(*) AS sold FROM %i i JOIN %i o ON o.id = i.order_id WHERE i.event_id = %d AND i.seat_key IS NULL AND o.status <> %s GROUP BY i.ticket_type_id', $this->table( 'order_items' ), $this->table( 'orders' ), $event_id->value(), 'cancelled' ), ARRAY_A );
		$sold = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$sold[ (int) $this->string( $row, 'ticket_type_id' ) ] = (int) $this->string( $row, 'sold' );
		}

		return $sold;
	}

	/**
	 * Locks the reservation row, so changes of one reservation run one after another.
	 *
	 * @param Reservation       $reservation The reservation.
	 * @param DateTimeImmutable $now         The current time.
	 *
	 * @throws Not_Found If the reservation has expired.
	 */
	private function lock( Reservation $reservation, DateTimeImmutable $now ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		if ( null === $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i WHERE id = %d AND expires_at > %s FOR UPDATE', $this->table( 'reservations' ), $reservation->id, $this->utc( $now ) ) ) ) {
			throw new Not_Found();
		}
	}

	/**
	 * Removes the reservation's own single-seat items among the seats, inside the caller's transaction.
	 *
	 * @param Reservation  $reservation The reservation.
	 * @param list<string> $seats       The seats.
	 */
	private function release_own_seats( Reservation $reservation, array $seats ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom tables; only placeholders are interpolated.
		$items = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT DISTINCT h.item_id FROM %i h JOIN %i i ON i.id = h.item_id WHERE h.reservation_id = %d AND i.whole_table = 0 AND h.seat_key IN (' . implode( ', ', array_fill( 0, count( $seats ), '%s' ) ) . ')', array_merge( array( $this->table( 'seat_holds' ), $this->table( 'reservation_items' ), $reservation->id ), $seats ) ) );
		// phpcs:enable

		foreach ( $items as $item ) {
			$where = array(
				'reservation_id' => $reservation->id,
				'item_id'        => (int) $item,
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			$this->wpdb->delete( $this->table( 'seat_holds' ), $where, array( '%d', '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			$this->wpdb->delete(
				$this->table( 'reservation_items' ),
				array(
					'reservation_id' => $reservation->id,
					'id'             => (int) $item,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Checks the ticket limit and the standing capacity with the rows locked, inside the caller's transaction.
	 *
	 * @param Reservation       $reservation    The reservation.
	 * @param int               $ticket_type_id The ticket type.
	 * @param int               $quantity       The tickets to add.
	 * @param int               $max_tickets    The limit of the reservation.
	 * @param int|null          $capacity       The standing capacity; null for seats.
	 * @param DateTimeImmutable $now            The current time.
	 *
	 * @throws Invalid_Reservation If a limit would be exceeded.
	 */
	private function check_limits( Reservation $reservation, int $ticket_type_id, int $quantity, int $max_tickets, ?int $capacity, DateTimeImmutable $now ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		if ( null !== $capacity ) {
			// The type row lock serialises standing reservations of one type across visitors. It comes before any
			// plain read, so the counts below see what others committed while this request waited.
			$this->wpdb->get_var( $this->wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $this->table( 'ticket_types' ), $ticket_type_id ) );
		}

		// The reservation row is locked by the caller, so two requests cannot both pass the limit.
		$held = (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COALESCE(SUM(quantity), 0) FROM %i WHERE reservation_id = %d', $this->table( 'reservation_items' ), $reservation->id ) );
		// phpcs:enable

		if ( $held + $quantity > $max_tickets ) {
			throw new Invalid_Reservation( 'limit_exceeded' );
		}

		if ( null === $capacity ) {
			return;
		}

		$taken = ( $this->held_standing( $reservation->event_id, $now )[ $ticket_type_id ] ?? 0 ) + ( $this->sold_standing( $reservation->event_id )[ $ticket_type_id ] ?? 0 );

		if ( $taken + $quantity > $capacity ) {
			throw new Invalid_Reservation( 'capacity' );
		}
	}

	/**
	 * Lazy expiry: an expired hold must not block the seat, even before the cleanup runs. Only holds that exist and
	 * are expired are deleted, by their key: a range delete would gap-lock free seats, and parallel holds of one free
	 * seat would then deadlock on their inserts (load test, ADR-0041).
	 *
	 * @param Reservation       $reservation The reservation.
	 * @param list<string>      $seats       The seats about to be held.
	 * @param DateTimeImmutable $now         The current time.
	 */
	private function delete_expired_holds( Reservation $reservation, array $seats, DateTimeImmutable $now ): void {
		$event = $reservation->event_id->value();
		$time  = $this->utc( $now );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; only placeholders are interpolated.
		$expired = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT seat_key FROM %i WHERE event_id = %d AND expires_at <= %s AND seat_key IN (' . implode( ', ', array_fill( 0, count( $seats ), '%s' ) ) . ')', array_merge( array( $this->table( 'seat_holds' ), $event, $time ), $seats ) ) );

		if ( array() !== $expired ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only placeholders are interpolated.
			$this->query( $this->wpdb->prepare( 'DELETE FROM %i WHERE event_id = %d AND expires_at <= %s AND seat_key IN (' . implode( ', ', array_fill( 0, count( $expired ), '%s' ) ) . ')', array_merge( array( $this->table( 'seat_holds' ), $event, $time ), $expired ) ) );
		}
	}

	/**
	 * Refuses seats that are sold. Holds and sales have separate keys, so after holding, a locking read sees sales
	 * committed meanwhile or waits for a checkout in progress (ADR-0024).
	 *
	 * @param Reservation  $reservation The reservation.
	 * @param list<string> $seats       The seats just held.
	 *
	 * @throws Seat_Taken If one of them is sold; the transaction rolls the item back.
	 */
	private function refuse_sold( Reservation $reservation, array $seats ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; only placeholders are interpolated.
		$sold = $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event_id = %d AND seat_key IN (' . implode( ', ', array_fill( 0, count( $seats ), '%s' ) ) . ') LOCK IN SHARE MODE', array_merge( array( $this->table( 'sold_seats' ), $reservation->event_id->value() ), $seats ) ) );

		if ( 0 !== (int) $sold ) {
			throw new Seat_Taken();
		}
	}

	/**
	 * Holds the seats in one statement; a seat held by anyone makes the whole item fail.
	 *
	 * @param Reservation  $reservation The reservation.
	 * @param int          $item_id     The item.
	 * @param list<string> $seats       The seats.
	 *
	 * @throws RuntimeException If the statement fails.
	 * @throws Seat_Taken       If not every seat could be held; the transaction rolls the item back.
	 */
	private function insert_holds( Reservation $reservation, int $item_id, array $seats ): void {
		$values = array( $this->table( 'seat_holds' ) );

		foreach ( $seats as $seat ) {
			array_push( $values, $reservation->event_id->value(), $seat, $reservation->id, $item_id, $this->utc( $reservation->expires_at ) );
		}

		// Parallel holds of overlapping seats (a table and its single seats) deadlock in INSERT IGNORE; locking the
		// seats first, in key order, queues them instead (load test, ADR-0041).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; only placeholders are interpolated.
		$this->wpdb->get_col( $this->wpdb->prepare( 'SELECT id FROM %i WHERE event_id = %d AND seat_key IN (' . implode( ', ', array_fill( 0, count( $seats ), '%s' ) ) . ') ORDER BY seat_key FOR UPDATE', array_merge( array( $this->table( 'event_seats' ), $reservation->event_id->value() ), $seats ) ) );

		// INSERT IGNORE skips seats that are held; the count tells whether all of them were stored.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders are interpolated; one value per placeholder.
		$sql = $this->wpdb->prepare( 'INSERT IGNORE INTO %i (event_id, seat_key, reservation_id, item_id, expires_at) VALUES ' . implode( ', ', array_fill( 0, count( $seats ), '(%d, %s, %d, %d, %s)' ) ), $values );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$inserted = null === $sql ? false : $this->wpdb->query( $sql );

		if ( false === $inserted ) {
			throw new RuntimeException( 'The seats could not be held.' );
		}

		if ( count( $seats ) !== $inserted ) {
			throw new Seat_Taken();
		}
	}

	/**
	 * Runs a prepared statement.
	 *
	 * @param string|null $sql The statement.
	 *
	 * @throws RuntimeException If it fails.
	 */
	private function query( ?string $sql ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared by the caller.
		if ( null === $sql || false === $this->wpdb->query( $sql ) ) {
			throw new RuntimeException( 'A reservation query failed.' );
		}
	}

	/**
	 * A column value as a string.
	 *
	 * @param array<array-key, mixed> $row    The row.
	 * @param string                  $column The column.
	 */
	private function string( array $row, string $column ): string {
		return is_scalar( $row[ $column ] ?? null ) ? (string) $row[ $column ] : '';
	}

	/**
	 * A time as a UTC string for the database.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::FORMAT );
	}

	/**
	 * A UTC string from the database as a time.
	 *
	 * @param string $value The value.
	 *
	 * @throws RuntimeException If it is malformed.
	 */
	private function from_utc( string $value ): DateTimeImmutable {
		$time = DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, new DateTimeZone( 'UTC' ) );

		if ( false === $time ) {
			throw new RuntimeException( 'Malformed time in the database.' );
		}

		return $time;
	}

	/**
	 * A table of the current site.
	 *
	 * @param string $name The table name without prefix.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

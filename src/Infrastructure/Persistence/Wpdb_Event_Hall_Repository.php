<?php
/**
 * Contains the Wpdb_Event_Hall_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Event_Hall;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Domain\Shared\Domain_Exception;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Stores event hall snapshots in `sd_event_halls` and their seats in `sd_event_seats` (ADR-0018).
 */
final class Wpdb_Event_Hall_Repository implements Event_Hall_Repository {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Seats per INSERT statement.
	 */
	private const SEAT_BATCH = 200;

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb        $wpdb        The database connection; its prefix follows `switch_to_blog()`.
	 * @param Transaction $transaction Runs the replacement all or nothing.
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction ) {}

	/**
	 * The hall of an event, or null. The stored layout is validated again.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @throws RuntimeException If the stored data is invalid.
	 */
	public function find( Event_Id $event_id ): ?Event_Hall {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d', $this->table( 'event_halls' ), $event_id->value() ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return null;
		}

		try {
			$template_id = (int) $this->string( $row, 'template_id' );

			return new Event_Hall(
				$event_id,
				0 === $template_id ? null : new Hall_Template_Id( $template_id ),
				$this->string( $row, 'template_name' ),
				(int) $this->string( $row, 'template_version' ),
				Hall_Layout::from_json( $this->string( $row, 'layout' ) ),
				$this->from_utc( $this->string( $row, 'created_at' ) )
			);
		} catch ( Domain_Exception $exception ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
			throw new RuntimeException( 'Invalid event hall in the database.', 0, $exception );
		}
	}

	/**
	 * The stored seats of an event, in layout order.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<Event_Seat>
	 */
	public function seats( Event_Id $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows  = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d ORDER BY id ASC', $this->table( 'event_seats' ), $event_id->value() ), ARRAY_A );
		$seats = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$seats[] = new Event_Seat(
				$this->string( $row, 'seat_key' ),
				$this->string( $row, 'object_id' ),
				$this->nullable( $row, 'table_number' ),
				null === $this->nullable( $row, 'seat_number' ) ? null : (int) $this->string( $row, 'seat_number' ),
				$this->nullable( $row, 'seat_row' ),
				$this->string( $row, 'label' ),
				null === $this->nullable( $row, 'ticket_type_id' ) ? null : (int) $this->string( $row, 'ticket_type_id' )
			);
		}

		return $seats;
	}

	/**
	 * Replaces the hall and seats of an event, or removes them, and increments the event version, all or nothing.
	 *
	 * @param Event             $event The event with the version it was loaded with.
	 * @param Event_Hall|null   $hall  The new hall, or null to remove it.
	 * @param DateTimeImmutable $now   The current time.
	 *
	 * @throws RuntimeException If the event was never stored.
	 */
	public function replace( Event $event, ?Event_Hall $hall, DateTimeImmutable $now ): void {
		if ( null === $event->id ) {
			throw new RuntimeException( 'The event has not been stored yet.' );
		}

		$event_id = $event->id->value();

		$this->transaction->run(
			function () use ( $event, $event_id, $hall, $now ): void {
				$this->claim( $event, $event_id, $now );
				$types = $this->assigned_types( $event_id );
				$this->clear( $event_id );

				if ( null !== $hall ) {
					$this->insert_hall( $event_id, $hall );
					$this->insert_seats( $event_id, $hall->seats() );
					$this->apply_types( $event_id, $types );
				}
			}
		);
	}

	/**
	 * Assigns ticket types to the tables and standalone seats of an event and increments the event version, all or
	 * nothing. Objects left out become unassigned (ADR-0019).
	 *
	 * @param Event              $event The event with the version it was loaded with.
	 * @param array<string, int> $types The ticket type ID per object ID.
	 * @param DateTimeImmutable  $now   The current time.
	 *
	 * @throws RuntimeException If the event was never stored.
	 */
	public function assign_types( Event $event, array $types, DateTimeImmutable $now ): void {
		if ( null === $event->id ) {
			throw new RuntimeException( 'The event has not been stored yet.' );
		}

		$event_id = $event->id->value();

		$this->transaction->run(
			function () use ( $event, $event_id, $types, $now ): void {
				$this->claim( $event, $event_id, $now );
				$this->apply_types( $event_id, $types );
			}
		);
	}

	/**
	 * The assigned ticket type per object ID.
	 *
	 * @param int $event_id The event ID.
	 *
	 * @return array<string, int>
	 */
	private function assigned_types( int $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows  = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT DISTINCT object_id, ticket_type_id FROM %i WHERE event_id = %d AND ticket_type_id IS NOT NULL', $this->table( 'event_seats' ), $event_id ), ARRAY_A );
		$types = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$types[ $this->string( $row, 'object_id' ) ] = (int) $this->string( $row, 'ticket_type_id' );
		}

		return $types;
	}

	/**
	 * Sets the ticket type of every seat: the one of its object, or NULL. Unknown object IDs match no seat.
	 *
	 * @param int                $event_id The event ID.
	 * @param array<string, int> $types    The ticket type ID per object ID.
	 *
	 * @throws RuntimeException If an update fails.
	 */
	private function apply_types( int $event_id, array $types ): void {
		$table   = $this->table( 'event_seats' );
		$queries = array( $this->wpdb->prepare( 'UPDATE %i SET ticket_type_id = NULL WHERE event_id = %d', $table, $event_id ) );
		$objects = array();

		foreach ( $types as $object_id => $type_id ) {
			$objects[ $type_id ][] = (string) $object_id;
		}

		foreach ( $objects as $type_id => $ids ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only placeholders are interpolated.
			$queries[] = $this->wpdb->prepare( 'UPDATE %i SET ticket_type_id = %d WHERE event_id = %d AND object_id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%s' ) ) . ')', array_merge( array( $table, $type_id, $event_id ), $ids ) );
		}

		foreach ( $queries as $sql ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			if ( null === $sql || false === $this->wpdb->query( $sql ) ) {
				throw new RuntimeException( 'The ticket types of the seats could not be stored.' );
			}
		}
	}

	/**
	 * Increments the event version if it is unchanged and still before sales; this also locks the event row.
	 *
	 * @param Event             $event    The event as loaded.
	 * @param int               $event_id The event ID.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @throws Concurrent_Modification If the event changed or left Draft/Preparing.
	 */
	private function claim( Event $event, int $event_id, DateTimeImmutable $now ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$updated = $this->wpdb->query( (string) $this->wpdb->prepare( 'UPDATE %i SET version = version + 1, updated_at = %s WHERE id = %d AND version = %d AND status IN (%s, %s)', $this->table( 'events' ), $this->utc( $now ), $event_id, $event->version, Event_Status::Draft->value, Event_Status::Preparing->value ) );

		if ( 1 !== $updated ) {
			throw new Concurrent_Modification( 'The event was changed in the meantime.' );
		}
	}

	/**
	 * Deletes the hall and seats of an event.
	 *
	 * @param int $event_id The event ID.
	 *
	 * @throws RuntimeException If a delete fails.
	 */
	private function clear( int $event_id ): void {
		foreach ( array( 'event_seats', 'event_halls' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			if ( false === $this->wpdb->delete( $this->table( $table ), array( 'event_id' => $event_id ), array( '%d' ) ) ) {
				throw new RuntimeException( 'The previous event hall could not be removed.' );
			}
		}
	}

	/**
	 * Inserts the hall row.
	 *
	 * @param int        $event_id The event ID.
	 * @param Event_Hall $hall     The hall.
	 *
	 * @throws RuntimeException If the database rejects the row.
	 */
	private function insert_hall( int $event_id, Event_Hall $hall ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table( 'event_halls' ),
			array(
				'event_id'         => $event_id,
				'template_id'      => $hall->template_id?->value(),
				'template_name'    => $hall->template_name,
				'template_version' => $hall->template_version,
				'layout'           => $hall->layout->to_json(),
				'seat_count'       => $hall->layout->seat_count(),
				'table_count'      => $hall->layout->table_count(),
				'created_at'       => $this->utc( $hall->created_at ),
			)
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The event hall could not be stored.' );
		}
	}

	/**
	 * Inserts the seats in batches; missing values are written as NULL, not as empty strings.
	 *
	 * @param int              $event_id The event ID.
	 * @param list<Event_Seat> $seats    The seats.
	 *
	 * @throws RuntimeException If the database rejects a batch.
	 */
	private function insert_seats( int $event_id, array $seats ): void {
		foreach ( array_chunk( $seats, self::SEAT_BATCH ) as $batch ) {
			$rows   = array();
			$values = array( $this->table( 'event_seats' ) );

			foreach ( $batch as $seat ) {
				$rows[] = self::seat_placeholders( $seat );
				$values = array_merge( $values, array_values( array_filter( array( $event_id, $seat->key, $seat->object_id, $seat->table_number, $seat->seat_number, $seat->row, $seat->label ), static fn( mixed $value ): bool => null !== $value ) ) );
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only placeholders and NULL are interpolated.
			$sql = $this->wpdb->prepare( 'INSERT INTO %i (event_id, seat_key, object_id, table_number, seat_number, seat_row, label) VALUES ' . implode( ', ', $rows ), $values );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			if ( null === $sql || count( $batch ) !== $this->wpdb->query( $sql ) ) {
				throw new RuntimeException( 'The event seats could not be stored.' );
			}
		}
	}

	/**
	 * The placeholders of one seat row; missing values become a literal NULL.
	 *
	 * @param Event_Seat $seat The seat.
	 *
	 * @return literal-string
	 */
	private static function seat_placeholders( Event_Seat $seat ): string {
		$table  = null === $seat->table_number ? 'NULL' : '%s';
		$number = null === $seat->seat_number ? 'NULL' : '%d';
		$row    = null === $seat->row ? 'NULL' : '%s';

		return '(%d, %s, %s, ' . $table . ', ' . $number . ', ' . $row . ', %s)';
	}

	/**
	 * A column of a row as a string.
	 *
	 * @param array<array-key, mixed> $row    The row.
	 * @param string                  $column The column.
	 */
	private function string( array $row, string $column ): string {
		return is_scalar( $row[ $column ] ?? null ) ? (string) $row[ $column ] : '';
	}

	/**
	 * A nullable column of a row.
	 *
	 * @param array<array-key, mixed> $row    The row.
	 * @param string                  $column The column.
	 */
	private function nullable( array $row, string $column ): ?string {
		return null === ( $row[ $column ] ?? null ) ? null : $this->string( $row, $column );
	}

	/**
	 * A time as a UTC database value.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::FORMAT );
	}

	/**
	 * A UTC database value as a time.
	 *
	 * @param string $value The value.
	 *
	 * @throws RuntimeException If the value is malformed.
	 */
	private function from_utc( string $value ): DateTimeImmutable {
		$time = DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, new DateTimeZone( 'UTC' ) );

		if ( false === $time ) {
			throw new RuntimeException( 'Malformed time in the database.' );
		}

		return $time;
	}

	/**
	 * A plugin table of the current site.
	 *
	 * @param string $name The short name.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

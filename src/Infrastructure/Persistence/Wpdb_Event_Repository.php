<?php
/**
 * Contains the Wpdb_Event_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * Stores the events of the current site in `{$wpdb->prefix}sd_events`. Times are stored in UTC.
 */
final class Wpdb_Event_Repository implements Event_Repository {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb $wpdb The database connection; its prefix follows `switch_to_blog()`.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * The event with an ID, or null.
	 *
	 * @param Event_Id $id The ID.
	 */
	public function find( Event_Id $id ): ?Event {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id->value() ), ARRAY_A );

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * A page of events, newest start first.
	 *
	 * @param Event_Status|null $status   Only events in this status, or all.
	 * @param int               $page     The page, starting at 1.
	 * @param int               $per_page The page size.
	 *
	 * @return list<Event>
	 */
	public function list( ?Event_Status $status, int $page, int $per_page ): array {
		$per_page = max( 1, $per_page );
		$offset   = ( max( 1, $page ) - 1 ) * $per_page;

		if ( null === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
			$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i ORDER BY starts_at DESC, id DESC LIMIT %d OFFSET %d', $this->table(), $per_page, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
			$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY starts_at DESC, id DESC LIMIT %d OFFSET %d', $this->table(), $status->value, $per_page, $offset ), ARRAY_A );
		}

		$events = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$events[] = $this->hydrate( $row );
		}

		return $events;
	}

	/**
	 * The number of events.
	 *
	 * @param Event_Status|null $status Only events in this status, or all.
	 */
	public function count( ?Event_Status $status ): int {
		if ( null === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
			return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $this->table(), $status->value ) );
	}

	/**
	 * Stores a new event.
	 *
	 * @param Event $event The event without an ID.
	 *
	 * @throws RuntimeException If the database rejects the row.
	 */
	public function insert( Event $event ): Event_Id {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table(),
			array_merge(
				$this->columns( $event ),
				array(
					'status'     => $event->status->value,
					'version'    => $event->version,
					'created_at' => $this->utc( $event->created_at ),
				)
			)
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The event could not be stored.' );
		}

		return new Event_Id( (int) $this->wpdb->insert_id );
	}

	/**
	 * Stores a changed event and increments its version.
	 *
	 * @param Event $event The event with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored version differs.
	 */
	public function update( Event $event ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$updated = $this->wpdb->update(
			$this->table(),
			array_merge(
				$this->columns( $event ),
				array(
					'status'  => $event->status->value,
					'version' => $event->version + 1,
				)
			),
			array(
				'id'      => $this->id( $event ),
				'version' => $event->version,
			)
		);

		if ( 1 !== $updated ) {
			throw new Concurrent_Modification( 'The event was changed in the meantime.' );
		}
	}

	/**
	 * Deletes an event that is still deletable.
	 *
	 * @param Event $event The event with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored event changed or is no longer deletable.
	 * @throws RuntimeException If the query cannot be prepared.
	 */
	public function delete( Event $event ): void {
		$sql = $this->wpdb->prepare( 'DELETE FROM %i WHERE id = %d AND version = %d AND status IN (%s, %s)', $this->table(), $this->id( $event ), $event->version, Event_Status::Draft->value, Event_Status::Preparing->value );

		if ( null === $sql ) {
			throw new RuntimeException( 'The delete query could not be prepared.' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$deleted = $this->wpdb->query( $sql );

		if ( 1 !== $deleted ) {
			throw new Concurrent_Modification( 'The event was changed in the meantime.' );
		}

		// The hall snapshot and ticket types go with the event (ADR-0018, ADR-0019); event IDs are never reused, so a failure here leaves only unreachable rows.
		foreach ( array( 'event_seats', 'event_halls', 'ticket_types' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			$this->wpdb->delete( ( new Table_Names( $this->wpdb->prefix ) )->get( $table ), array( 'event_id' => $this->id( $event ) ), array( '%d' ) );
		}
	}

	/**
	 * The editable columns and the update time.
	 *
	 * @param Event $event The event.
	 *
	 * @return array<string, string|int|null>
	 */
	private function columns( Event $event ): array {
		$data = $event->data;

		return array(
			'name'               => $data->name,
			'venue'              => $data->venue,
			'notes'              => $data->notes,
			'starts_at'          => $this->utc( $data->starts_at ),
			'ends_at'            => $this->utc( $data->ends_at ),
			'sales_start'        => null === $data->sales_start ? null : $this->utc( $data->sales_start ),
			'sales_end'          => null === $data->sales_end ? null : $this->utc( $data->sales_end ),
			'auto_cancel_unpaid' => $data->auto_cancel_unpaid ? 1 : 0,
			'max_tickets'        => $data->max_tickets,
			'updated_at'         => $this->utc( $event->updated_at ),
		);
	}

	/**
	 * Builds an event from a row.
	 *
	 * @param array<array-key, mixed> $row The row.
	 *
	 * @throws RuntimeException If the stored status is unknown.
	 */
	private function hydrate( array $row ): Event {
		$status = Event_Status::tryFrom( $this->string( $row, 'status' ) );

		if ( null === $status ) {
			throw new RuntimeException( 'Unknown event status in the database.' );
		}

		return new Event(
			new Event_Id( (int) $this->string( $row, 'id' ) ),
			new Event_Data(
				$this->string( $row, 'name' ),
				$this->string( $row, 'venue' ),
				$this->string( $row, 'notes' ),
				$this->from_utc( $this->string( $row, 'starts_at' ) ),
				$this->from_utc( $this->string( $row, 'ends_at' ) ),
				$this->optional_time( $row, 'sales_start' ),
				$this->optional_time( $row, 'sales_end' ),
				'1' === $this->string( $row, 'auto_cancel_unpaid' ),
				(int) $this->string( $row, 'max_tickets' )
			),
			$status,
			(int) $this->string( $row, 'version' ),
			$this->from_utc( $this->string( $row, 'created_at' ) ),
			$this->from_utc( $this->string( $row, 'updated_at' ) )
		);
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
	 * A nullable time column.
	 *
	 * @param array<array-key, mixed> $row    The row.
	 * @param string                  $column The column.
	 */
	private function optional_time( array $row, string $column ): ?DateTimeImmutable {
		return null === ( $row[ $column ] ?? null ) ? null : $this->from_utc( $this->string( $row, $column ) );
	}

	/**
	 * The ID of a stored event.
	 *
	 * @param Event $event The event.
	 *
	 * @throws RuntimeException If the event was never stored.
	 */
	private function id( Event $event ): int {
		if ( null === $event->id ) {
			throw new RuntimeException( 'The event has not been stored yet.' );
		}

		return $event->id->value();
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
	 * The events table of the current site.
	 */
	private function table(): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( 'events' );
	}
}

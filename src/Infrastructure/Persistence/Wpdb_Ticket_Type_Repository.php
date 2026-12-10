<?php
/**
 * Contains the Wpdb_Ticket_Type_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Shared\Domain_Exception;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Data;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use SkautDance\Events\Infrastructure\Database\Transaction;
use wpdb;

/**
 * Stores ticket types in `sd_ticket_types`. Times are stored in UTC, money in minor units (ADR-0012, ADR-0019).
 */
final class Wpdb_Ticket_Type_Repository implements Ticket_Type_Repository {

	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Constructs the repository.
	 *
	 * @param wpdb        $wpdb        The database connection; its prefix follows `switch_to_blog()`.
	 * @param Transaction $transaction Runs a change and its seat cleanup all or nothing.
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction ) {}

	/**
	 * A ticket type, or null.
	 *
	 * @param Ticket_Type_Id $id The ID.
	 */
	public function find( Ticket_Type_Id $id ): ?Ticket_Type {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( 'ticket_types' ), $id->value() ), ARRAY_A );

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * The ticket types of an event, oldest first.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<Ticket_Type>
	 */
	public function for_event( Event_Id $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows  = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d ORDER BY id ASC', $this->table( 'ticket_types' ), $event_id->value() ), ARRAY_A );
		$types = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$types[] = $this->hydrate( $row );
		}

		return $types;
	}

	/**
	 * Stores a new ticket type.
	 *
	 * @param Ticket_Type $type The type without an ID.
	 *
	 * @throws RuntimeException If the database rejects the row.
	 */
	public function insert( Ticket_Type $type ): Ticket_Type_Id {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $this->wpdb->insert(
			$this->table( 'ticket_types' ),
			array_merge(
				$this->columns( $type ),
				array(
					'event_id'   => $type->event_id->value(),
					'version'    => $type->version,
					'created_at' => $this->utc( $type->created_at ),
				)
			)
		);

		if ( 1 !== $inserted ) {
			throw new RuntimeException( 'The ticket type could not be stored.' );
		}

		return new Ticket_Type_Id( (int) $this->wpdb->insert_id );
	}

	/**
	 * Stores a changed type and increments its version, if the type and the event status are unchanged. A standing
	 * type loses its seat assignment.
	 *
	 * @param Ticket_Type  $type   The type with the version it was loaded with.
	 * @param Event_Status $status The event status the change was checked against.
	 */
	public function update( Ticket_Type $type, Event_Status $status ): void {
		// NULL is passed as an empty string and turned back into NULL by NULLIF, so the statement stays a literal.
		$values = array_map( static fn( string|int|null $value ): string|int => $value ?? '', array_values( $this->columns( $type ) ) );

		$this->transaction->run(
			function () use ( $type, $status, $values ): void {
				$this->guarded( 'UPDATE %i SET name = %s, description = %s, kind = %s, price = %d, table_price = NULLIF(%s, \'\'), currency = %s, capacity = NULLIF(%s, \'\'), sales_start = NULLIF(%s, \'\'), sales_end = NULLIF(%s, \'\'), visibility = %s, active = %d, updated_at = %s, version = version + 1 WHERE', $type, $status, $values );

				if ( Ticket_Kind::Standing === $type->data->kind ) {
					$this->unassign( $type );
				}
			}
		);
	}

	/**
	 * Deletes a type and unassigns its seats, if the type and the event status are unchanged.
	 *
	 * @param Ticket_Type  $type   The type with the version it was loaded with.
	 * @param Event_Status $status The event status the deletion was checked against.
	 */
	public function delete( Ticket_Type $type, Event_Status $status ): void {
		$this->transaction->run(
			function () use ( $type, $status ): void {
				$this->guarded( 'DELETE FROM %i WHERE', $type, $status, array() );
				$this->unassign( $type );
			}
		);
	}

	/**
	 * Runs an UPDATE or DELETE of one type that matches only the loaded version and the checked event status, so it
	 * cannot race a status change (ADR-0019).
	 *
	 * @param literal-string   $statement The statement up to `WHERE`, with `%i` for the table; column names, NULL and
	 *                                    placeholders only.
	 * @param Ticket_Type      $type      The type as loaded.
	 * @param Event_Status     $status    The checked event status.
	 * @param list<string|int> $values    Values of the placeholders between the table and `WHERE`.
	 *
	 * @throws Concurrent_Modification If no row matched.
	 * @throws RuntimeException If the query fails.
	 */
	private function guarded( string $statement, Ticket_Type $type, Event_Status $status, array $values ): void {
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Literal statements of this class; values passed as an array.
		$sql = $this->wpdb->prepare(
			$statement . ' id = %d AND version = %d AND event_id IN (SELECT id FROM %i WHERE id = %d AND status = %s)',
			array_merge( array( $this->table( 'ticket_types' ) ), $values, array( $this->id( $type ), $type->version, $this->table( 'events' ), $type->event_id->value(), $status->value ) )
		);

		if ( null === $sql ) {
			throw new RuntimeException( 'The ticket type query could not be prepared.' );
		}

		$changed = $this->wpdb->query( $sql );
		// phpcs:enable

		if ( false === $changed ) {
			throw new RuntimeException( 'The ticket type could not be stored.' );
		}

		if ( 1 !== $changed ) {
			throw new Concurrent_Modification( 'The ticket type or its event was changed in the meantime.' );
		}
	}

	/**
	 * Clears the type from the seats of its event.
	 *
	 * @param Ticket_Type $type The type.
	 *
	 * @throws RuntimeException If the update fails.
	 */
	private function unassign( Ticket_Type $type ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$updated = $this->wpdb->query( (string) $this->wpdb->prepare( 'UPDATE %i SET ticket_type_id = NULL WHERE event_id = %d AND ticket_type_id = %d', $this->table( 'event_seats' ), $type->event_id->value(), $this->id( $type ) ) );

		if ( false === $updated ) {
			throw new RuntimeException( 'The seats could not be unassigned.' );
		}
	}

	/**
	 * The editable columns and the update time, in the order of the UPDATE statement.
	 *
	 * @param Ticket_Type $type The type.
	 *
	 * @return array<string, string|int|null>
	 */
	private function columns( Ticket_Type $type ): array {
		$data = $type->data;

		return array(
			'name'        => $data->name,
			'description' => $data->description,
			'kind'        => $data->kind->value,
			'price'       => $data->price->minor_amount(),
			'table_price' => $data->table_price?->minor_amount(),
			'currency'    => $data->price->currency()->code(),
			'capacity'    => $data->capacity,
			'sales_start' => null === $data->sales_start ? null : $this->utc( $data->sales_start ),
			'sales_end'   => null === $data->sales_end ? null : $this->utc( $data->sales_end ),
			'visibility'  => $data->visibility->value,
			'active'      => $data->active ? 1 : 0,
			'updated_at'  => $this->utc( $type->updated_at ),
		);
	}

	/**
	 * Builds a ticket type from a row.
	 *
	 * @param array<array-key, mixed> $row The row.
	 *
	 * @throws RuntimeException If the stored data is invalid.
	 */
	private function hydrate( array $row ): Ticket_Type {
		$kind       = Ticket_Kind::tryFrom( $this->string( $row, 'kind' ) );
		$visibility = Ticket_Visibility::tryFrom( $this->string( $row, 'visibility' ) );

		if ( null === $kind || null === $visibility ) {
			throw new RuntimeException( 'Unknown ticket type kind or visibility in the database.' );
		}

		try {
			$currency = Currency::from_code( $this->string( $row, 'currency' ) );

			return new Ticket_Type(
				new Ticket_Type_Id( (int) $this->string( $row, 'id' ) ),
				new Event_Id( (int) $this->string( $row, 'event_id' ) ),
				new Ticket_Type_Data(
					$this->string( $row, 'name' ),
					$this->string( $row, 'description' ),
					$kind,
					new Money( (int) $this->string( $row, 'price' ), $currency ),
					null === $this->nullable( $row, 'table_price' ) ? null : new Money( (int) $this->string( $row, 'table_price' ), $currency ),
					null === $this->nullable( $row, 'capacity' ) ? null : (int) $this->string( $row, 'capacity' ),
					$this->optional_time( $row, 'sales_start' ),
					$this->optional_time( $row, 'sales_end' ),
					$visibility,
					'1' === $this->string( $row, 'active' )
				),
				(int) $this->string( $row, 'version' ),
				$this->from_utc( $this->string( $row, 'created_at' ) ),
				$this->from_utc( $this->string( $row, 'updated_at' ) )
			);
		} catch ( Domain_Exception $exception ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
			throw new RuntimeException( 'Invalid ticket type in the database.', 0, $exception );
		}
	}

	/**
	 * The ID of a stored type.
	 *
	 * @param Ticket_Type $type The type.
	 *
	 * @throws RuntimeException If the type was never stored.
	 */
	private function id( Ticket_Type $type ): int {
		if ( null === $type->id ) {
			throw new RuntimeException( 'The ticket type has not been stored yet.' );
		}

		return $type->id->value();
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
	 * An optional UTC time column.
	 *
	 * @param array<array-key, mixed> $row    The row.
	 * @param string                  $column The column.
	 */
	private function optional_time( array $row, string $column ): ?DateTimeImmutable {
		$value = $this->nullable( $row, $column );

		return null === $value ? null : $this->from_utc( $value );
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

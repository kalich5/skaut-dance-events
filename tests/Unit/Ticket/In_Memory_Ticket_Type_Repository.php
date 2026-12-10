<?php
/**
 * Contains the In_Memory_Ticket_Type_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Ticket;

use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;

/**
 * Ticket types in memory, with the same version and event status checks as the database.
 */
final class In_Memory_Ticket_Type_Repository implements Ticket_Type_Repository {

	/**
	 * The types by ID.
	 *
	 * @var array<int, Ticket_Type>
	 */
	public array $types = array();

	/**
	 * Constructs the repository.
	 *
	 * @param In_Memory_Event_Repository $events The events whose status is checked.
	 */
	public function __construct( private readonly In_Memory_Event_Repository $events ) {}

	/**
	 * A ticket type, or null.
	 *
	 * @param Ticket_Type_Id $id The ID.
	 */
	public function find( Ticket_Type_Id $id ): ?Ticket_Type {
		return $this->types[ $id->value() ] ?? null;
	}

	/**
	 * The ticket types of an event.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<Ticket_Type>
	 */
	public function for_event( Event_Id $event_id ): array {
		return array_values( array_filter( $this->types, static fn( Ticket_Type $type ): bool => $type->event_id->equals( $event_id ) ) );
	}

	/**
	 * Stores a new type.
	 *
	 * @param Ticket_Type $type The type.
	 */
	public function insert( Ticket_Type $type ): Ticket_Type_Id {
		$id                          = new Ticket_Type_Id( count( $this->types ) + 1 );
		$this->types[ $id->value() ] = new Ticket_Type( $id, $type->event_id, $type->data, $type->version, $type->created_at, $type->updated_at );

		return $id;
	}

	/**
	 * Stores a changed type.
	 *
	 * @param Ticket_Type  $type   The type as loaded.
	 * @param Event_Status $status The checked event status.
	 */
	public function update( Ticket_Type $type, Event_Status $status ): void {
		$id                 = $this->check( $type, $status );
		$this->types[ $id ] = new Ticket_Type( $type->id, $type->event_id, $type->data, $type->version + 1, $type->created_at, $type->updated_at );
	}

	/**
	 * Deletes a type.
	 *
	 * @param Ticket_Type  $type   The type as loaded.
	 * @param Event_Status $status The checked event status.
	 */
	public function delete( Ticket_Type $type, Event_Status $status ): void {
		unset( $this->types[ $this->check( $type, $status ) ] );
	}

	/**
	 * The ID if the stored version and event status match.
	 *
	 * @param Ticket_Type  $type   The type as loaded.
	 * @param Event_Status $status The checked event status.
	 *
	 * @throws Concurrent_Modification If not.
	 */
	private function check( Ticket_Type $type, Event_Status $status ): int {
		$id     = $type->id?->value() ?? 0;
		$stored = $this->types[ $id ] ?? null;

		if ( null === $stored || $stored->version !== $type->version || $this->events->find( $type->event_id )?->status !== $status ) {
			throw new Concurrent_Modification( 'Changed.' );
		}

		return $id;
	}
}

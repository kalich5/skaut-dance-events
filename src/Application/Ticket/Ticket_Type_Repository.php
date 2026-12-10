<?php
/**
 * Contains the Ticket_Type_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Ticket;

use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;

/**
 * Stores the ticket types of the current site's events.
 */
interface Ticket_Type_Repository {

	/**
	 * A ticket type, or null.
	 *
	 * @param Ticket_Type_Id $id The ID.
	 */
	public function find( Ticket_Type_Id $id ): ?Ticket_Type;

	/**
	 * The ticket types of an event, oldest first.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<Ticket_Type>
	 */
	public function for_event( Event_Id $event_id ): array;

	/**
	 * Stores a new ticket type.
	 *
	 * @param Ticket_Type $type The type without an ID.
	 */
	public function insert( Ticket_Type $type ): Ticket_Type_Id;

	/**
	 * Stores a changed type and increments its version. A standing type loses its seat assignment.
	 *
	 * @param Ticket_Type  $type   The type with the version it was loaded with.
	 * @param Event_Status $status The event status the change was checked against.
	 *
	 * @throws Concurrent_Modification If the type changed or the event status moved on; nothing is written.
	 */
	public function update( Ticket_Type $type, Event_Status $status ): void;

	/**
	 * Deletes a type and unassigns its seats.
	 *
	 * @param Ticket_Type  $type   The type with the version it was loaded with.
	 * @param Event_Status $status The event status the deletion was checked against.
	 *
	 * @throws Concurrent_Modification If the type changed or the event status moved on; nothing is written.
	 */
	public function delete( Ticket_Type $type, Event_Status $status ): void;
}

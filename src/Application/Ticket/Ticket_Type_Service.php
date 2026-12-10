<?php
/**
 * Contains the Ticket_Type_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Ticket;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Ticket\Invalid_Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Data;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Locked;

/**
 * Use cases for ticket types and their assignment to the seats of the event hall (ADR-0019).
 */
final class Ticket_Type_Service {

	/**
	 * Constructs the service.
	 *
	 * @param Event_Repository       $events The events.
	 * @param Ticket_Type_Repository $types  The ticket types.
	 * @param Event_Hall_Repository  $halls  The event halls and seats.
	 * @param Clock                  $clock  The clock.
	 */
	public function __construct(
		private readonly Event_Repository $events,
		private readonly Ticket_Type_Repository $types,
		private readonly Event_Hall_Repository $halls,
		private readonly Clock $clock
	) {}

	/**
	 * Adds a ticket type to an event.
	 *
	 * @param Event_Id         $event_id The event.
	 * @param Ticket_Type_Data $data     The fields.
	 *
	 * @throws Not_Found If the event does not exist on this site.
	 */
	public function create( Event_Id $event_id, Ticket_Type_Data $data ): Ticket_Type_Id {
		$this->event( $event_id );

		return $this->types->insert( Ticket_Type::create( $event_id, $data, $this->clock->now() ) );
	}

	/**
	 * Changes a ticket type.
	 *
	 * @param Ticket_Type_Id   $id      The type.
	 * @param int              $version The version the user loaded.
	 * @param Ticket_Type_Data $data    The new fields.
	 *
	 * @throws Not_Found If the type or its event does not exist; also Concurrent_Modification for a stale version and
	 *                   Ticket_Type_Locked for kind or lower capacity after sales opened.
	 */
	public function update( Ticket_Type_Id $id, int $version, Ticket_Type_Data $data ): void {
		$type  = $this->type( $id, $version );
		$event = $this->event( $type->event_id );

		$this->types->update( $type->with_data( $data, $event->status, $this->clock->now() ), $event->status );
	}

	/**
	 * Deletes a ticket type before sales.
	 *
	 * @param Ticket_Type_Id $id      The type.
	 * @param int            $version The version the user loaded.
	 *
	 * @throws Not_Found If the type or its event does not exist; also Concurrent_Modification for a stale version and
	 *                   Ticket_Type_Locked after sales opened.
	 */
	public function delete( Ticket_Type_Id $id, int $version ): void {
		$type  = $this->type( $id, $version );
		$event = $this->event( $type->event_id );
		$type->assert_deletable( $event->status );

		$this->types->delete( $type, $event->status );
	}

	/**
	 * Assigns seated ticket types to the tables and standalone seats of the event hall; objects left out are not
	 * for sale.
	 *
	 * @param Event_Id           $event_id The event.
	 * @param int                $version  The event version the user loaded.
	 * @param array<string, int> $types    The ticket type ID per object ID.
	 *
	 * @throws Not_Found If the event or its hall does not exist.
	 * @throws Concurrent_Modification If the event version differs.
	 * @throws Ticket_Type_Locked If sales opened.
	 * @throws Invalid_Ticket_Type If an object is not in the hall or a type is not a seated type of the event.
	 */
	public function assign( Event_Id $event_id, int $version, array $types ): void {
		$event = $this->event( $event_id );

		if ( $event->version !== $version ) {
			throw new Concurrent_Modification( 'The event was changed in the meantime.' );
		}

		if ( ! $event->status->allows_hall_change() ) {
			throw new Ticket_Type_Locked( 'Seats cannot be assigned once sales opened.' );
		}

		$objects = array_map( static fn( Event_Seat $seat ): string => $seat->object_id, $this->halls->seats( $event_id ) );

		if ( array() === $objects ) {
			throw new Not_Found( 'The event has no hall.' );
		}

		if ( array() !== array_diff( array_map( 'strval', array_keys( $types ) ), $objects ) ) {
			throw new Invalid_Ticket_Type( 'assignment', 'unknown_object' );
		}

		$seated = array();

		foreach ( $this->types->for_event( $event_id ) as $type ) {
			if ( null !== $type->id && Ticket_Kind::Seated === $type->data->kind ) {
				$seated[] = $type->id->value();
			}
		}

		if ( array() !== array_diff( $types, $seated ) ) {
			throw new Invalid_Ticket_Type( 'assignment', 'invalid_type' );
		}

		$this->halls->assign_types( $event, $types, $this->clock->now() );
	}

	/**
	 * The event.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @throws Not_Found If it does not exist on this site.
	 */
	private function event( Event_Id $event_id ): Event {
		$event = $this->events->find( $event_id );

		if ( null === $event ) {
			throw new Not_Found( 'Event not found.' );
		}

		return $event;
	}

	/**
	 * The ticket type with the loaded version.
	 *
	 * @param Ticket_Type_Id $id      The type.
	 * @param int            $version The loaded version.
	 *
	 * @throws Not_Found If it does not exist on this site.
	 * @throws Concurrent_Modification If the version differs.
	 */
	private function type( Ticket_Type_Id $id, int $version ): Ticket_Type {
		$type = $this->types->find( $id );

		if ( null === $type ) {
			throw new Not_Found( 'Ticket type not found.' );
		}

		if ( $type->version !== $version ) {
			throw new Concurrent_Modification( 'The ticket type was changed in the meantime.' );
		}

		return $type;
	}
}

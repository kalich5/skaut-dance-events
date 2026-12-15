<?php
/**
 * Contains the Public_Hall_Map class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Frontend;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Application\Reservation\Seat_Holds;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;

/**
 * Reads the public hall map of an event; nothing of a non-public event leaves this class (ADR-0020).
 */
final class Public_Hall_Map {

	/**
	 * Event statuses the public can see.
	 */
	private const PUBLIC_STATUSES = array( Event_Status::Sales_Open, Event_Status::Sales_Paused, Event_Status::Closed );

	/**
	 * Constructs the query.
	 *
	 * @param Event_Repository       $events The events.
	 * @param Event_Hall_Repository  $halls  The event halls and seats.
	 * @param Ticket_Type_Repository $types  The ticket types.
	 * @param Clock                  $clock  The clock.
	 * @param Seat_Holds             $holds  What active reservations hold.
	 */
	public function __construct(
		private readonly Event_Repository $events,
		private readonly Event_Hall_Repository $halls,
		private readonly Ticket_Type_Repository $types,
		private readonly Clock $clock,
		private readonly Seat_Holds $holds
	) {}

	/**
	 * The map of a public event, or null when the event does not exist or is not public.
	 *
	 * @param int $id The event ID from the block.
	 */
	public function for_event( int $id ): ?Hall_Map {
		$event = $id > 0 ? $this->events->find( new Event_Id( $id ) ) : null;

		if ( null === $event || null === $event->id || ! in_array( $event->status, self::PUBLIC_STATUSES, true ) ) {
			return null;
		}

		$now   = $this->clock->now();
		$types = $this->public_types( $event->id );
		$hall  = $this->halls->find( $event->id );
		$seats = array();

		$all  = null === $hall ? array() : $this->halls->seats( $event->id );
		$held = array_flip( $this->holds->held_seats( $event->id, $now ) );
		$sold = array_flip( $this->holds->sold_seats( $event->id ) );

		foreach ( $all as $seat ) {
			$type = $types[ (int) $seat->ticket_type ] ?? null;

			if ( null !== $type ) {
				$seats[ $seat->key ] = array(
					'type'      => $type,
					'available' => $type->is_on_sale( $event, $now ) && ! isset( $held[ $seat->key ] ) && ! isset( $sold[ $seat->key ] ),
					'reserved'  => isset( $held[ $seat->key ] ),
				);
			}
		}

		$available = array();
		$standing  = $this->holds->held_standing( $event->id, $now );
		$sold      = $this->holds->sold_standing( $event->id );

		foreach ( $types as $type_id => $type ) {
			$available[ $type_id ] = match ( true ) {
				! $type->is_on_sale( $event, $now ) => 0,
				Ticket_Kind::Standing === $type->data->kind => max( 0, (int) $type->data->capacity - ( $standing[ $type_id ] ?? 0 ) - ( $sold[ $type_id ] ?? 0 ) ),
				default => count( array_filter( $seats, static fn( array $seat ): bool => $seat['type'] === $type && $seat['available'] ) ),
			};
		}

		return new Hall_Map( $event, $hall?->layout, Sales_State::of( $event, $now ), $seats, array_values( $types ), $available, $all );
	}

	/**
	 * The public, active ticket types of an event, keyed by ID.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return array<int, Ticket_Type>
	 */
	private function public_types( Event_Id $event_id ): array {
		$types = array();

		foreach ( $this->types->for_event( $event_id ) as $type ) {
			if ( null !== $type->id && Ticket_Visibility::Public === $type->data->visibility && $type->data->active ) {
				$types[ $type->id->value() ] = $type;
			}
		}

		return $types;
	}
}

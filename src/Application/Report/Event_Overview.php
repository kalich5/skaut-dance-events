<?php
/**
 * Contains the Event_Overview class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Report;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Application\Reservation\Seat_Holds;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;

/**
 * The live figures of an event that are not in its orders (ADR-0032): capacity, held tickets and the sales state.
 */
final class Event_Overview {

	/**
	 * Constructs the overview.
	 *
	 * @param Event_Hall_Repository  $halls The event halls.
	 * @param Ticket_Type_Repository $types The ticket types.
	 * @param Seat_Holds             $holds The active reservations.
	 * @param Clock                  $clock The clock.
	 */
	public function __construct(
		private readonly Event_Hall_Repository $halls,
		private readonly Ticket_Type_Repository $types,
		private readonly Seat_Holds $holds,
		private readonly Clock $clock
	) {}

	/**
	 * The figures of a stored event.
	 *
	 * @param Event $event The event.
	 *
	 * @return array{capacity: int, held: int, sales: Sales_State}
	 */
	public function of( Event $event ): array {
		if ( null === $event->id ) {
			return array(
				'capacity' => 0,
				'held'     => 0,
				'sales'    => Sales_State::Not_Started,
			);
		}

		$now      = $this->clock->now();
		$capacity = count( array_filter( $this->halls->seats( $event->id ), static fn ( $seat ): bool => null !== $seat->ticket_type ) );

		foreach ( $this->types->for_event( $event->id ) as $type ) {
			if ( Ticket_Kind::Standing === $type->data->kind && $type->data->active ) {
				$capacity += (int) $type->data->capacity;
			}
		}

		return array(
			'capacity' => $capacity,
			'held'     => count( $this->holds->held_seats( $event->id, $now ) ) + array_sum( $this->holds->held_standing( $event->id, $now ) ),
			'sales'    => match ( $event->status ) {
				Event_Status::Draft, Event_Status::Preparing => Sales_State::Not_Started,
				Event_Status::Archived => Sales_State::Ended,
				default => Sales_State::of( $event, $now ),
			},
		);
	}
}

<?php
/**
 * Contains the Seat_Holds interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Reservation;

use DateTimeImmutable;
use SkautDance\Events\Domain\Event\Event_Id;

/**
 * What active reservations hold of an event; read by the public map (ADR-0020, ADR-0022).
 */
interface Seat_Holds {

	/**
	 * The keys of seats held by reservations that have not expired.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return list<string>
	 */
	public function held_seats( Event_Id $event_id, DateTimeImmutable $now ): array;

	/**
	 * Standing tickets held by reservations that have not expired.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return array<int, int> Ticket type ID => held tickets.
	 */
	public function held_standing( Event_Id $event_id, DateTimeImmutable $now ): array;
}

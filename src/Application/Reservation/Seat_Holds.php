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
 * What active reservations hold and orders have sold of an event; read by the public map (ADR-0020, ADR-0022,
 * ADR-0024).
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

	/**
	 * The keys of sold seats.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<string>
	 */
	public function sold_seats( Event_Id $event_id ): array;

	/**
	 * Sold standing tickets of orders that are not cancelled.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return array<int, int> Ticket type ID => sold tickets.
	 */
	public function sold_standing( Event_Id $event_id ): array;
}

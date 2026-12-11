<?php
/**
 * Contains the Reservation_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Reservation;

use DateTimeImmutable;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Domain\Reservation\Reservation;

/**
 * Stores reservations of the current site. Every change is atomic (ADR-0004, ADR-0022).
 */
interface Reservation_Repository extends Seat_Holds {

	/**
	 * Stores a new, empty reservation.
	 *
	 * @param Event_Id          $event_id   The event.
	 * @param string            $token_hash The SHA-256 hash of the token.
	 * @param DateTimeImmutable $expires_at When it expires.
	 * @param DateTimeImmutable $now        The current time.
	 */
	public function create( Event_Id $event_id, string $token_hash, DateTimeImmutable $expires_at, DateTimeImmutable $now ): void;

	/**
	 * The reservation with this token hash, unless it has expired.
	 *
	 * @param string            $token_hash The hash.
	 * @param DateTimeImmutable $now        The current time.
	 */
	public function find( string $token_hash, DateTimeImmutable $now ): ?Reservation;

	/**
	 * Adds an item and holds its seats, all or nothing, after checking the limits with the rows locked.
	 *
	 * @param Reservation       $reservation    The reservation.
	 * @param int               $ticket_type_id The ticket type.
	 * @param string|null       $object_id      The seat key or the table's object ID; null for standing tickets.
	 * @param bool              $whole_table    Whether the item is a whole table.
	 * @param list<string>      $seats          The seats to hold; empty for standing tickets.
	 * @param int               $quantity       The number of tickets.
	 * @param int               $max_tickets    The most tickets the reservation may hold.
	 * @param int|null          $capacity       The capacity of a standing type; null for seats.
	 * @param DateTimeImmutable $now            The current time.
	 *
	 * @throws Not_Found           If the reservation has expired.
	 * @throws Invalid_Reservation If the limit or the capacity would be exceeded.
	 * @throws Seat_Taken          If another reservation holds one of the seats.
	 */
	public function add_item( Reservation $reservation, int $ticket_type_id, ?string $object_id, bool $whole_table, array $seats, int $quantity, int $max_tickets, ?int $capacity, DateTimeImmutable $now ): void;

	/**
	 * Removes an item and releases its seats.
	 *
	 * @param Reservation $reservation The reservation.
	 * @param int         $item_id     The item.
	 *
	 * @return bool Whether the reservation had the item.
	 */
	public function remove_item( Reservation $reservation, int $item_id ): bool;

	/**
	 * Deletes a reservation and releases everything it holds.
	 *
	 * @param Reservation $reservation The reservation.
	 */
	public function delete( Reservation $reservation ): void;

	/**
	 * Deletes expired reservations, their items and holds.
	 *
	 * @param DateTimeImmutable $now The current time.
	 *
	 * @return int The number of deleted reservations.
	 */
	public function delete_expired( DateTimeImmutable $now ): int;
}

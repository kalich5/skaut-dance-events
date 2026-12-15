<?php
/**
 * Contains the Fake_Reservation_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Reservation;

use DateTimeImmutable;
use LogicException;
use SkautDance\Events\Application\Reservation\Reservation_Repository;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Reservation\Reservation;

/**
 * Holds what a test sets; storing reservations needs the database, so the integration tests cover it.
 */
final class Fake_Reservation_Repository implements Reservation_Repository {

	/**
	 * Held seat keys per event ID.
	 *
	 * @var array<int, list<string>>
	 */
	public array $seats = array();

	/**
	 * Held standing tickets per event ID and type ID.
	 *
	 * @var array<int, array<int, int>>
	 */
	public array $standing = array();

	/**
	 * Sold seat keys per event ID.
	 *
	 * @var array<int, list<string>>
	 */
	public array $sold = array();

	/**
	 * Sold standing tickets per event ID and type ID.
	 *
	 * @var array<int, array<int, int>>
	 */
	public array $sold_standing = array();

	/**
	 * The held seats set by the test.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return list<string>
	 */
	public function held_seats( Event_Id $event_id, DateTimeImmutable $now ): array {
		return $this->seats[ $event_id->value() ] ?? array();
	}

	/**
	 * The held standing tickets set by the test.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @return array<int, int>
	 */
	public function held_standing( Event_Id $event_id, DateTimeImmutable $now ): array {
		return $this->standing[ $event_id->value() ] ?? array();
	}

	/**
	 * The sold seats set by the test.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<string>
	 */
	public function sold_seats( Event_Id $event_id ): array {
		return $this->sold[ $event_id->value() ] ?? array();
	}

	/**
	 * The sold standing tickets set by the test.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return array<int, int>
	 */
	public function sold_standing( Event_Id $event_id ): array {
		return $this->sold_standing[ $event_id->value() ] ?? array();
	}

	/**
	 * Not supported.
	 *
	 * @param Event_Id          $event_id   The event.
	 * @param string            $token_hash The hash.
	 * @param DateTimeImmutable $expires_at The expiry.
	 * @param DateTimeImmutable $now        The current time.
	 *
	 * @throws LogicException Always.
	 */
	public function create( Event_Id $event_id, string $token_hash, DateTimeImmutable $expires_at, DateTimeImmutable $now ): void {
		throw new LogicException( 'Not supported in unit tests.' );
	}

	/**
	 * No reservations.
	 *
	 * @param string            $token_hash The hash.
	 * @param DateTimeImmutable $now        The current time.
	 */
	public function find( string $token_hash, DateTimeImmutable $now ): ?Reservation {
		return null;
	}

	/**
	 * Not supported.
	 *
	 * @param Reservation       $reservation    The reservation.
	 * @param int               $ticket_type_id The type.
	 * @param string|null       $object_id      The object.
	 * @param bool              $whole_table    Whether it is a table.
	 * @param list<string>      $seats          The seats.
	 * @param int               $quantity       The quantity.
	 * @param int               $max_tickets    The limit.
	 * @param int|null          $capacity       The capacity.
	 * @param DateTimeImmutable $now            The current time.
	 *
	 * @throws LogicException Always.
	 */
	public function add_item( Reservation $reservation, int $ticket_type_id, ?string $object_id, bool $whole_table, array $seats, int $quantity, int $max_tickets, ?int $capacity, DateTimeImmutable $now ): void {
		throw new LogicException( 'Not supported in unit tests.' );
	}

	/**
	 * Nothing to remove.
	 *
	 * @param Reservation $reservation The reservation.
	 * @param int         $item_id     The item.
	 */
	public function remove_item( Reservation $reservation, int $item_id ): bool {
		return false;
	}

	/**
	 * Nothing to delete.
	 *
	 * @param Reservation $reservation The reservation.
	 */
	public function delete( Reservation $reservation ): void {}

	/**
	 * Nothing to delete.
	 *
	 * @param DateTimeImmutable $now The current time.
	 */
	public function delete_expired( DateTimeImmutable $now ): int {
		return 0;
	}
}

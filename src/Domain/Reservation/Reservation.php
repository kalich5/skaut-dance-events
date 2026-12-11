<?php
/**
 * Contains the Reservation class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Reservation;

use DateTimeImmutable;
use SkautDance\Events\Domain\Event\Event_Id;

/**
 * A visitor's temporary hold on seats and tickets of one event (requirement 07, ADR-0022).
 */
final class Reservation {

	/**
	 * How long a reservation holds its items; adding items does not extend it.
	 */
	public const DURATION = '+15 minutes';

	/**
	 * Constructs the reservation.
	 *
	 * @param int                    $id         The database ID.
	 * @param Event_Id               $event_id   The event.
	 * @param DateTimeImmutable      $expires_at When the hold ends.
	 * @param list<Reservation_Item> $items      The items, oldest first.
	 */
	public function __construct(
		public readonly int $id,
		public readonly Event_Id $event_id,
		public readonly DateTimeImmutable $expires_at,
		public readonly array $items
	) {}

	/**
	 * The number of tickets held: seats plus standing tickets.
	 */
	public function ticket_count(): int {
		return array_sum( array_map( static fn( Reservation_Item $item ): int => $item->quantity, $this->items ) );
	}
}

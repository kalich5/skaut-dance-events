<?php
/**
 * Contains the Reservation_Item class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Reservation;

/**
 * One line of a reservation: a seat, a whole table or standing tickets of one type.
 */
final class Reservation_Item {

	/**
	 * Constructs the item.
	 *
	 * @param int          $id             The database ID.
	 * @param int          $ticket_type_id The ticket type.
	 * @param string|null  $object_id      The seat key or the table's object ID; null for standing tickets.
	 * @param bool         $whole_table    Whether the item is one whole table.
	 * @param int          $quantity       The number of tickets (seats of the table, 1 for a seat).
	 * @param list<string> $seats          The held seat keys; empty for standing tickets.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $ticket_type_id,
		public readonly ?string $object_id,
		public readonly bool $whole_table,
		public readonly int $quantity,
		public readonly array $seats
	) {}
}

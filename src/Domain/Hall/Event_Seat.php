<?php
/**
 * Contains the Event_Seat class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

/**
 * A sellable seat of an event hall. Table seats carry the table number and seat number; standalone seats a row.
 */
final class Event_Seat {

	/**
	 * Constructs the seat.
	 *
	 * @param string      $key          Unique within the event: `<object id>:<seat number>` or the standalone seat's object ID.
	 * @param string      $object_id    The layout object (table or seat) the seat belongs to.
	 * @param string|null $table_number The table number, for table seats.
	 * @param int|null    $seat_number  The seat number at the table, for table seats.
	 * @param string|null $row          The row, for standalone seats that have one.
	 * @param string      $label        The seat label.
	 * @param int|null    $ticket_type  The assigned ticket type ID, or null when the seat is not for sale (ADR-0019).
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $object_id,
		public readonly ?string $table_number,
		public readonly ?int $seat_number,
		public readonly ?string $row,
		public readonly string $label,
		public readonly ?int $ticket_type = null
	) {}
}

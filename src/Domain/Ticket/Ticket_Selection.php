<?php
/**
 * Contains the Ticket_Selection class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

/**
 * What is being bought for one ticket type: a number of seats, a whole table, or standing tickets. Carries no price.
 */
final class Ticket_Selection {

	/**
	 * Validates the selection.
	 *
	 * @param Ticket_Type $type        The ticket type, loaded on the server.
	 * @param int         $quantity    The number of tickets (for a whole table: its seats).
	 * @param bool        $whole_table Whether the seats are one whole table.
	 *
	 * @throws Invalid_Ticket_Type If the quantity is not positive or a standing type is bought as a table.
	 */
	public function __construct(
		public readonly Ticket_Type $type,
		public readonly int $quantity,
		public readonly bool $whole_table
	) {
		if ( $quantity < 1 ) {
			throw new Invalid_Ticket_Type( 'quantity', 'not_positive' );
		}

		if ( $whole_table && Ticket_Kind::Seated !== $type->data->kind ) {
			throw new Invalid_Ticket_Type( 'quantity', 'not_a_table' );
		}
	}
}

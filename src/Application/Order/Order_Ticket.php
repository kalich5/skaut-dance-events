<?php
/**
 * Contains the Order_Ticket class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use SkautDance\Events\Domain\Money\Money;

/**
 * One ticket of a new order, priced by the server, with the type name kept for history.
 */
final class Order_Ticket {

	/**
	 * Constructs the ticket.
	 *
	 * @param int         $ticket_type_id The ticket type.
	 * @param string      $type_name      The type name at the time of purchase.
	 * @param string|null $seat_key       The seat; null for standing tickets.
	 * @param string|null $table_id       The table bought as a whole; null otherwise.
	 * @param Money       $price          The price of this ticket.
	 * @param string|null $attendee_name  The optional attendee name.
	 */
	public function __construct(
		public readonly int $ticket_type_id,
		public readonly string $type_name,
		public readonly ?string $seat_key,
		public readonly ?string $table_id,
		public readonly Money $price,
		public readonly ?string $attendee_name
	) {}
}

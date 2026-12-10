<?php
/**
 * Contains the Priced_Line class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

use SkautDance\Events\Domain\Money\Money;

/**
 * One priced selection.
 */
final class Priced_Line {

	/**
	 * Constructs the line.
	 *
	 * @param Ticket_Selection $selection         The selection.
	 * @param Money            $unit_price        The price of one ticket of the type.
	 * @param Money            $total             The price of the line.
	 * @param bool             $table_price_used  Whether the whole-table price was applied.
	 */
	public function __construct(
		public readonly Ticket_Selection $selection,
		public readonly Money $unit_price,
		public readonly Money $total,
		public readonly bool $table_price_used
	) {}
}

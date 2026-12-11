<?php
/**
 * Contains the Hall_Map class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Frontend;

use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Ticket\Ticket_Type;

/**
 * What the public may see of an event: its hall, public ticket types and the state of every seat (ADR-0020).
 */
final class Hall_Map {

	/**
	 * Constructs the map.
	 *
	 * @param Event                                                                    $event     The event.
	 * @param Hall_Layout|null                                                         $layout    The hall, or null when the event has none.
	 * @param Sales_State                                                              $sales     What to say about the sales.
	 * @param array<string, array{type: Ticket_Type, available: bool, reserved: bool}> $seats     Seat key => its public type, whether it can be bought now and whether a reservation holds it. Seats without a public type are missing: not for sale.
	 * @param list<Ticket_Type>                                                        $types     The public, active types.
	 * @param array<int, int>                                                          $available Type ID => available seats, or standing tickets.
	 * @param list<Event_Seat>                                                         $all_seats All seats of the hall in layout order, for sale or not.
	 */
	public function __construct(
		public readonly Event $event,
		public readonly ?Hall_Layout $layout,
		public readonly Sales_State $sales,
		public readonly array $seats,
		public readonly array $types,
		public readonly array $available,
		public readonly array $all_seats
	) {}
}

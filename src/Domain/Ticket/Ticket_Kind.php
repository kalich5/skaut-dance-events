<?php
/**
 * Contains the Ticket_Kind enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

/**
 * Whether a ticket type is sold for seats of the hall or as standing tickets with a capacity (ADR-0019).
 */
enum Ticket_Kind: string {
	case Seated   = 'seated';
	case Standing = 'standing';
}

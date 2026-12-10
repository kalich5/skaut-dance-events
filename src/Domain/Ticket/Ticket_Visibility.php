<?php
/**
 * Contains the Ticket_Visibility enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

/**
 * Whether the public page offers a ticket type; hidden types are for admin sales (ADR-0019).
 */
enum Ticket_Visibility: string {
	case Public = 'public';
	case Hidden = 'hidden';
}

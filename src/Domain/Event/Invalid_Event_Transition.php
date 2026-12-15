<?php
/**
 * Contains the Invalid_Event_Transition class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Event;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An event status transition that is not allowed.
 */
final class Invalid_Event_Transition extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param Event_Status $from The current status.
	 * @param Event_Status $to   The requested status.
	 */
	public function __construct( public readonly Event_Status $from, public readonly Event_Status $to ) {
		parent::__construct( sprintf( 'An event cannot move from %s to %s.', $from->value, $to->value ) );
	}
}

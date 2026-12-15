<?php
/**
 * Contains the Invalid_Order_Transition class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Order;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An order status transition that is not allowed.
 */
final class Invalid_Order_Transition extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param Order_Status $from The current status.
	 * @param Order_Status $to   The requested status.
	 */
	public function __construct( public readonly Order_Status $from, public readonly Order_Status $to ) {
		parent::__construct( sprintf( 'An order cannot move from %s to %s.', $from->value, $to->value ) );
	}
}

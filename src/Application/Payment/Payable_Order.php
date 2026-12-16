<?php
/**
 * Contains the Payable_Order class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use SkautDance\Events\Application\Order\Order;
use SkautDance\Events\Domain\Money\Money;

/**
 * An order found by its variable symbol, with its total.
 */
final class Payable_Order {

	/**
	 * Constructs it.
	 *
	 * @param Order $order The order.
	 * @param Money $total The order total.
	 */
	public function __construct( public readonly Order $order, public readonly Money $total ) {}
}

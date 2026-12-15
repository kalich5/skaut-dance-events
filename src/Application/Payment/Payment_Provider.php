<?php
/**
 * Contains the Payment_Provider interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use SkautDance\Events\Application\Order\Placed_Order;

/**
 * A way to pay an order (requirement 08). The MVP has bank transfer only.
 */
interface Payment_Provider {

	/**
	 * How to pay the order, or null when the provider is not configured.
	 *
	 * @param Placed_Order $order      The order.
	 * @param string       $event_name The event, for the payment message.
	 */
	public function instructions( Placed_Order $order, string $event_name ): ?Payment_Instructions;
}

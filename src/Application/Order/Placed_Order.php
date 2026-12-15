<?php
/**
 * Contains the Placed_Order class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use DateTimeImmutable;
use SkautDance\Events\Application\Payment\Payment_Instructions;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Payment\Variable_Symbol;

/**
 * What the buyer learns about a new order.
 */
final class Placed_Order {

	/**
	 * Constructs the result.
	 *
	 * @param int                   $id              The order ID.
	 * @param Variable_Symbol       $variable_symbol The payment reference.
	 * @param Order_Status          $status          The status.
	 * @param Money                 $total           The amount to pay.
	 * @param DateTimeImmutable     $due_at          The payment deadline.
	 * @param ?Payment_Instructions $payment     How to pay it; null when no payment method is configured.
	 */
	public function __construct(
		public readonly int $id,
		public readonly Variable_Symbol $variable_symbol,
		public readonly Order_Status $status,
		public readonly Money $total,
		public readonly DateTimeImmutable $due_at,
		public readonly ?Payment_Instructions $payment = null
	) {}
}

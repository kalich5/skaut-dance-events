<?php
/**
 * Contains the Order class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use DateTimeImmutable;
use SkautDance\Events\Domain\Order\Order_Status;

/**
 * The state of an order the lifecycle needs (ADR-0025).
 */
final class Order {

	/**
	 * Constructs the order.
	 *
	 * @param int               $id       The order id.
	 * @param int               $event_id The event.
	 * @param Order_Status      $status   The status.
	 * @param DateTimeImmutable $due_at   The payment deadline.
	 * @param int               $version  The version for optimistic locking.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $event_id,
		public readonly Order_Status $status,
		public readonly DateTimeImmutable $due_at,
		public readonly int $version
	) {}
}

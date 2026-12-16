<?php
/**
 * Contains the Queued_Email class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Email;

use DateTimeImmutable;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Domain\Order\Order_Status;

/**
 * An email waiting to be sent, with the current state of its order (ADR-0027).
 */
final class Queued_Email {

	/**
	 * Constructs the email.
	 *
	 * @param int          $id         The queue row.
	 * @param Email_Type   $type       The email.
	 * @param int          $attempts   Attempts so far.
	 * @param Placed_Order $order      The order as it is now.
	 * @param string       $first_name The buyer's first name.
	 * @param string       $last_name  The buyer's last name.
	 * @param string       $email      The buyer's email address.
	 * @param string       $event      The event name.
	 */
	public function __construct(
		public readonly int $id,
		public readonly Email_Type $type,
		public readonly int $attempts,
		public readonly Placed_Order $order,
		public readonly string $first_name,
		public readonly string $last_name,
		public readonly string $email,
		public readonly string $event
	) {}

	/**
	 * Whether the email still makes sense: a reminder only while the order is unpaid and pending.
	 */
	public function is_current(): bool {
		return Email_Type::Payment_Reminder !== $this->type || Order_Status::Pending_Payment === $this->order->status;
	}

	/**
	 * When to try again after a failed attempt (5, then 30 minutes), or null after the last attempt.
	 *
	 * @param DateTimeImmutable $now The current time.
	 */
	public function retry_at( DateTimeImmutable $now ): ?DateTimeImmutable {
		return match ( $this->attempts + 1 ) {
			1       => $now->modify( '+5 minutes' ),
			2       => $now->modify( '+30 minutes' ),
			default => null,
		};
	}
}

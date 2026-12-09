<?php
/**
 * Contains the Order_Status enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Order;

/**
 * The status of an order and its allowed transitions (requirement 06, ADR-0006).
 *
 * Who may perform a transition is decided by the application layer.
 */
enum Order_Status: string {

	case Pending_Payment = 'pending_payment';
	case Overdue         = 'overdue';
	case Paid            = 'paid';
	case Cancelled       = 'cancelled';

	/**
	 * Whether the order may move to a status.
	 *
	 * @param Order_Status $target The new status.
	 */
	public function can_transition_to( Order_Status $target ): bool {
		return in_array( $target, $this->allowed_targets(), true );
	}

	/**
	 * Moves the order to a status.
	 *
	 * @param Order_Status $target The new status.
	 *
	 * @throws Invalid_Order_Transition If the transition is not allowed.
	 */
	public function transition_to( Order_Status $target ): Order_Status {
		if ( ! $this->can_transition_to( $target ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Enum arguments, not output.
			throw new Invalid_Order_Transition( $this, $target );
		}

		return $target;
	}

	/**
	 * The statuses this status may move to.
	 *
	 * @return list<Order_Status>
	 */
	private function allowed_targets(): array {
		return match ( $this ) {
			self::Pending_Payment => array( self::Paid, self::Overdue, self::Cancelled ),
			self::Overdue         => array( self::Paid, self::Pending_Payment, self::Cancelled ),
			self::Paid            => array( self::Cancelled ),
			self::Cancelled       => array(),
		};
	}
}

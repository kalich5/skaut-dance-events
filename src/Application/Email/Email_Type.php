<?php
/**
 * Contains the Email_Type enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Email;

use SkautDance\Events\Domain\Order\Order_Status;

/**
 * The transactional emails (requirement 09, ADR-0027).
 */
enum Email_Type: string {

	case Order_Created    = 'order_created';
	case Payment_Reminder = 'payment_reminder';
	case Overdue          = 'overdue';
	case Cancelled        = 'cancelled';
	case Paid             = 'paid';

	/**
	 * The email an order status change sends, if any; a deadline extension sends none.
	 *
	 * @param Order_Status $target The new status.
	 */
	public static function for_status( Order_Status $target ): ?self {
		return match ( $target ) {
			Order_Status::Overdue   => self::Overdue,
			Order_Status::Cancelled => self::Cancelled,
			Order_Status::Paid      => self::Paid,
			default                 => null,
		};
	}

	/**
	 * Whether the email includes the payment instructions.
	 */
	public function has_payment(): bool {
		return in_array( $this, array( self::Order_Created, self::Payment_Reminder, self::Overdue ), true );
	}
}

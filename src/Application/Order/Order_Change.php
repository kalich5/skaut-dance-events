<?php
/**
 * Contains the Order_Change class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use DateTimeImmutable;
use SkautDance\Events\Domain\Order\Order_Status;

/**
 * One status change of an order, as stored in its history (ADR-0025).
 */
final class Order_Change {

	public const CHECKOUT          = 'checkout';
	public const DEADLINE_PASSED   = 'deadline_passed';
	public const GRACE_EXPIRED     = 'grace_expired';
	public const ADMIN_CANCEL      = 'admin_cancel';
	public const DEADLINE_EXTENDED = 'deadline_extended';
	public const PAID              = 'paid';
	public const DETAILS_CHANGED   = 'details_changed';

	/**
	 * Constructs the change.
	 *
	 * @param Order_Status      $target The new status.
	 * @param DateTimeImmutable $due_at The payment deadline after the change.
	 * @param ?int              $actor  The WordPress user; null for the system.
	 * @param string            $reason One of the reason constants.
	 * @param ?string           $note   An optional note.
	 */
	public function __construct(
		public readonly Order_Status $target,
		public readonly DateTimeImmutable $due_at,
		public readonly ?int $actor,
		public readonly string $reason,
		public readonly ?string $note = null
	) {}
}

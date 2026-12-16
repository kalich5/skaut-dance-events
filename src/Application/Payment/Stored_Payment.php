<?php
/**
 * Contains the Stored_Payment class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use SkautDance\Events\Domain\Money\Money;

/**
 * An imported payment as matching and review need it (ADR-0029).
 */
final class Stored_Payment {

	public const UNMATCHED    = 'unmatched';
	public const MATCHED      = 'matched';
	public const NEEDS_REVIEW = 'needs_review';
	public const RESOLVED     = 'resolved';

	/**
	 * Constructs the payment.
	 *
	 * @param int         $id              The payment.
	 * @param Money       $amount          The amount.
	 * @param string      $variable_symbol The variable symbol, or empty.
	 * @param string      $status          One of the constants.
	 * @param string|null $reason          Why it needs review.
	 * @param int|null    $order_id        The linked order.
	 */
	public function __construct(
		public readonly int $id,
		public readonly Money $amount,
		public readonly string $variable_symbol,
		public readonly string $status,
		public readonly ?string $reason,
		public readonly ?int $order_id
	) {}

	/**
	 * Whether a person may still act on it.
	 */
	public function is_open(): bool {
		return self::UNMATCHED === $this->status || self::NEEDS_REVIEW === $this->status;
	}
}

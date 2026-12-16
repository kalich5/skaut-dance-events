<?php
/**
 * Contains the Payment_Instructions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use DateTimeImmutable;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Payment\Variable_Symbol;

/**
 * What the customer needs to pay an order by bank transfer (ADR-0026).
 */
final class Payment_Instructions {

	/**
	 * Constructs the instructions.
	 *
	 * @param string            $account The account in national format.
	 * @param string            $iban    The IBAN.
	 * @param string            $holder  The account holder; may be empty.
	 * @param Money             $amount  The amount.
	 * @param Variable_Symbol   $symbol  The variable symbol.
	 * @param DateTimeImmutable $due_at  The due date in the site timezone.
	 * @param string            $message The message for the payee.
	 * @param string            $spd     The QR Platba (SPD) string.
	 */
	public function __construct(
		public readonly string $account,
		public readonly string $iban,
		public readonly string $holder,
		public readonly Money $amount,
		public readonly Variable_Symbol $symbol,
		public readonly DateTimeImmutable $due_at,
		public readonly string $message,
		public readonly string $spd
	) {}
}

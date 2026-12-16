<?php
/**
 * Contains the Bank_Payment class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Payment;

use DateTimeImmutable;
use SkautDance\Events\Domain\Money\Money;

/**
 * One incoming payment from a bank statement (ADR-0028).
 */
final class Bank_Payment {

	/**
	 * Constructs the payment.
	 *
	 * @param string|null       $transaction_id  The bank's transaction ID, if the statement has one.
	 * @param DateTimeImmutable $booked_on       The booking date (UTC midnight).
	 * @param Money             $amount          The positive amount.
	 * @param string            $variable_symbol The variable symbol, digits without leading zeros, or empty.
	 * @param string            $counter_account The payer's account, or empty.
	 * @param string            $message         The message for the payee, or empty.
	 */
	public function __construct(
		public readonly ?string $transaction_id,
		public readonly DateTimeImmutable $booked_on,
		public readonly Money $amount,
		public readonly string $variable_symbol,
		public readonly string $counter_account,
		public readonly string $message
	) {}

	/**
	 * The deduplication key: the bank's transaction ID, otherwise all fields, so a re-imported or overlapping
	 * statement adds nothing.
	 */
	public function fingerprint(): string {
		if ( null !== $this->transaction_id ) {
			return hash( 'sha256', 'id|' . $this->transaction_id );
		}

		return hash(
			'sha256',
			implode(
				'|',
				array(
					'row',
					$this->booked_on->format( 'Y-m-d' ),
					(string) $this->amount->minor_amount(),
					$this->amount->currency()->code(),
					$this->variable_symbol,
					$this->counter_account,
					$this->message,
				)
			)
		);
	}
}

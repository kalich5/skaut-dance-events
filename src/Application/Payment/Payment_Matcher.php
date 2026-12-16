<?php
/**
 * Contains the Payment_Matcher class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Order\Order_Change;
use SkautDance\Events\Application\Order\Order_Repository;
use SkautDance\Events\Domain\Order\Invalid_Order_Transition;
use SkautDance\Events\Domain\Order\Order_Status;

/**
 * Applies imported payments to orders (ADR-0007, ADR-0029): only an exact, unambiguous payment (alone or with the
 * order's earlier partial payments) pays an order; everything else is flagged for a Payment Manager, who links,
 * pays or resolves it with a note.
 */
final class Payment_Matcher {

	public const UNKNOWN_SYMBOL = 'unknown_symbol';
	public const WRONG_CURRENCY = 'wrong_currency';
	public const LATE           = 'late';
	public const DUPLICATE      = 'duplicate';
	public const PARTIAL        = 'partial';
	public const OVERPAID       = 'overpaid';
	public const REOPENED       = 'reopened';

	/**
	 * Payments tried per run.
	 */
	private const BATCH = 500;

	/**
	 * Constructs the matcher.
	 *
	 * @param Payment_Ledger   $payments The payments.
	 * @param Order_Repository $orders   The orders.
	 * @param Clock            $clock    The clock.
	 */
	public function __construct(
		private readonly Payment_Ledger $payments,
		private readonly Order_Repository $orders,
		private readonly Clock $clock
	) {}

	/**
	 * Tries the unmatched, unknown-symbol and partial payments.
	 *
	 * @return int The number of orders paid.
	 */
	public function match_pending(): int {
		$paid = 0;

		foreach ( $this->payments->candidates( self::BATCH ) as $payment ) {
			try {
				$paid += $this->match( $payment ) ? 1 : 0;
			} catch ( Concurrent_Modification ) {
				continue; // Changed meanwhile; the next run tries again.
			}
		}

		return $paid;
	}

	/**
	 * Links a payment to the order with a symbol and marks the order paid. A note is required when the order's
	 * payments do not add up to its total.
	 *
	 * @param int    $payment_id      The payment.
	 * @param string $variable_symbol The order's symbol.
	 * @param int    $actor           The user.
	 * @param string $note            The note, may be empty.
	 *
	 * @throws Invalid_Payment_Action If it cannot be done. A concurrent change of the payment or order surfaces as
	 *                                Concurrent_Modification.
	 */
	public function pay( int $payment_id, string $variable_symbol, int $actor, string $note ): void {
		$payment = $this->open( $payment_id );
		$target  = $this->target( $variable_symbol );

		if ( ! $payment->amount->currency()->equals( $target->total->currency() ) ) {
			throw new Invalid_Payment_Action( 'currency' );
		}

		if ( '' === $note && $this->sum( $payment, $target ) !== $target->total->minor_amount() ) {
			throw new Invalid_Payment_Action( 'note' );
		}

		try {
			$this->complete( $payment, $target, $actor, '' === $note ? null : $note );
		} catch ( Invalid_Order_Transition ) {
			throw new Invalid_Payment_Action( 'order_state' );
		}
	}

	/**
	 * Links a payment to an order without changing the order, and closes it.
	 *
	 * @param int    $payment_id      The payment.
	 * @param string $variable_symbol The order's symbol.
	 * @param int    $actor           The user.
	 * @param string $note            The note, may be empty.
	 *
	 * @throws Invalid_Payment_Action  If it cannot be done.
	 * @throws Concurrent_Modification If the payment changed meanwhile.
	 */
	public function link( int $payment_id, string $variable_symbol, int $actor, string $note ): void {
		$payment = $this->open( $payment_id );
		$target  = $this->target( $variable_symbol );

		$this->payments->mark( $payment, Stored_Payment::RESOLVED, $payment->reason, $target->order->id, $actor, '' === $note ? null : $note, $this->clock->now() );
	}

	/**
	 * Closes a payment with a note, e.g. money returned outside the plugin.
	 *
	 * @param int    $payment_id The payment.
	 * @param int    $actor      The user.
	 * @param string $note       The note.
	 *
	 * @throws Invalid_Payment_Action If it cannot be done. A concurrent change surfaces as Concurrent_Modification.
	 */
	public function resolve( int $payment_id, int $actor, string $note ): void {
		$payment = $this->open( $payment_id );

		if ( '' === $note ) {
			throw new Invalid_Payment_Action( 'note' );
		}

		$this->payments->mark( $payment, Stored_Payment::RESOLVED, $payment->reason, $payment->order_id, $actor, $note, $this->clock->now() );
	}

	/**
	 * Returns a resolved payment to review, e.g. after a mistake. Matched payments and order changes stay.
	 *
	 * @param int    $payment_id The payment.
	 * @param int    $actor      The user.
	 * @param string $note       The reason; required.
	 *
	 * @throws Not_Found              If the payment does not exist.
	 * @throws Invalid_Payment_Action If it is not resolved or the note is missing. A concurrent change surfaces as Concurrent_Modification.
	 */
	public function reopen( int $payment_id, int $actor, string $note ): void {
		$payment = $this->payments->find( $payment_id );

		if ( null === $payment ) {
			throw new Not_Found( 'Payment not found.' );
		}

		if ( Stored_Payment::RESOLVED !== $payment->status ) {
			throw new Invalid_Payment_Action( 'not_resolved' );
		}

		if ( '' === $note ) {
			throw new Invalid_Payment_Action( 'note' );
		}

		$this->payments->mark( $payment, Stored_Payment::NEEDS_REVIEW, $payment->reason ?? self::REOPENED, $payment->order_id, $actor, $note, $this->clock->now() );
	}

	/**
	 * Matches one payment automatically.
	 *
	 * @param Stored_Payment $payment The payment.
	 *
	 * @return bool Whether it paid an order.
	 */
	private function match( Stored_Payment $payment ): bool {
		$target = '' === $payment->variable_symbol ? null : $this->payments->order_for_symbol( $payment->variable_symbol );

		if ( null === $target ) {
			$this->flag( $payment, self::UNKNOWN_SYMBOL, null );

			return false;
		}

		$reason = $this->reason( $payment, $target );

		if ( null !== $reason ) {
			$this->flag( $payment, $reason, $target->order->id );

			return false;
		}

		$this->complete( $payment, $target, null, null );

		return true;
	}

	/**
	 * Why a payment cannot pay the order automatically, or null when it pays it exactly.
	 *
	 * @param Stored_Payment $payment The payment.
	 * @param Payable_Order  $target  The order.
	 */
	private function reason( Stored_Payment $payment, Payable_Order $target ): ?string {
		$sum = $this->sum( $payment, $target );

		return match ( true ) {
			! $payment->amount->currency()->equals( $target->total->currency() ) => self::WRONG_CURRENCY,
			Order_Status::Cancelled === $target->order->status => self::LATE,
			Order_Status::Paid === $target->order->status => self::DUPLICATE,
			$sum < $target->total->minor_amount() => self::PARTIAL,
			$sum > $target->total->minor_amount() => self::OVERPAID,
			default => null,
		};
	}

	/**
	 * Marks the order paid and its payments matched, in one transaction.
	 *
	 * @param Stored_Payment $payment The payment.
	 * @param Payable_Order  $target  The order.
	 * @param int|null       $actor   The user, null when automatic.
	 * @param string|null    $note    The note.
	 */
	private function complete( Stored_Payment $payment, Payable_Order $target, ?int $actor, ?string $note ): void {
		$order = $target->order;
		$now   = $this->clock->now();

		$this->orders->change(
			$order,
			new Order_Change( $order->status->transition_to( Order_Status::Paid ), $order->due_at, $actor, Order_Change::PAID, $note ),
			$now,
			function () use ( $payment, $order, $actor, $note, $now ): void {
				$this->payments->mark( $payment, Stored_Payment::MATCHED, null, $order->id, $actor, $note, $now );
				$this->payments->match_partials( $order->id );
			}
		);
	}

	/**
	 * Flags a payment for review unless it already is for the same reason.
	 *
	 * @param Stored_Payment $payment  The payment.
	 * @param string         $reason   The reason.
	 * @param int|null       $order_id The linked order.
	 */
	private function flag( Stored_Payment $payment, string $reason, ?int $order_id ): void {
		if ( Stored_Payment::NEEDS_REVIEW === $payment->status && $reason === $payment->reason && $order_id === $payment->order_id ) {
			return;
		}

		$this->payments->mark( $payment, Stored_Payment::NEEDS_REVIEW, $reason, $order_id, null, null, $this->clock->now() );
	}

	/**
	 * The payment plus the order's other partial payments, in minor units.
	 *
	 * @param Stored_Payment $payment The payment.
	 * @param Payable_Order  $target  The order.
	 */
	private function sum( Stored_Payment $payment, Payable_Order $target ): int {
		return $payment->amount->minor_amount() + $this->payments->partial_total( $target->order->id, $payment->id );
	}

	/**
	 * A payment a person may still act on.
	 *
	 * @param int $id The payment.
	 *
	 * @throws Not_Found              If there is no such payment.
	 * @throws Invalid_Payment_Action If it is already matched or resolved.
	 */
	private function open( int $id ): Stored_Payment {
		$payment = $this->payments->find( $id );

		if ( null === $payment ) {
			throw new Not_Found( 'Payment not found.' );
		}

		if ( ! $payment->is_open() ) {
			throw new Invalid_Payment_Action( 'closed' );
		}

		return $payment;
	}

	/**
	 * The order with a symbol.
	 *
	 * @param string $variable_symbol The symbol as entered.
	 *
	 * @throws Invalid_Payment_Action If no order has it.
	 */
	private function target( string $variable_symbol ): Payable_Order {
		$symbol = ltrim( trim( $variable_symbol ), '0' );
		$target = 1 === preg_match( '/^\d{1,10}$/', $symbol ) ? $this->payments->order_for_symbol( $symbol ) : null;

		if ( null === $target ) {
			throw new Invalid_Payment_Action( 'symbol' );
		}

		return $target;
	}
}

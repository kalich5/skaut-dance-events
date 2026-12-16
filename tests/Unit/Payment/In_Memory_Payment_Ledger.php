<?php
/**
 * Contains the In_Memory_Payment_Ledger class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Payment;

use DateTimeImmutable;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Payment\Payable_Order;
use SkautDance\Events\Application\Payment\Payment_Ledger;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Stored_Payment;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Tests\Unit\Order\In_Memory_Order_Repository;

/**
 * Payments in memory; orders and totals come from an in-memory order repository.
 */
final class In_Memory_Payment_Ledger implements Payment_Ledger {

	/**
	 * The payments by id.
	 *
	 * @var array<int, Stored_Payment>
	 */
	public array $payments = array();

	/**
	 * Notes and actors by payment id.
	 *
	 * @var array<int, array{actor: int|null, note: string|null}>
	 */
	public array $notes = array();

	/**
	 * Order totals in CZK minor units and symbols by order id.
	 *
	 * @var array<int, array{symbol: string, total: int}>
	 */
	public array $order_data = array();

	/**
	 * Constructs the ledger.
	 *
	 * @param In_Memory_Order_Repository $orders The orders.
	 */
	public function __construct( private readonly In_Memory_Order_Repository $orders ) {}

	/**
	 * Adds a payment.
	 *
	 * @param int    $id     The id.
	 * @param int    $amount Minor units.
	 * @param string $symbol The VS.
	 */
	public function add( int $id, int $amount, string $symbol ): void {
		$this->payments[ $id ] = new Stored_Payment( $id, new Money( $amount, Currency::czk() ), $symbol, Stored_Payment::UNMATCHED, null, null );
	}

	/**
	 * Candidates.
	 *
	 * @param int $limit The batch size.
	 *
	 * @return list<Stored_Payment>
	 */
	public function candidates( int $limit ): array {
		return array_values(
			array_filter(
				$this->payments,
				static fn ( Stored_Payment $payment ): bool => Stored_Payment::UNMATCHED === $payment->status
					|| ( Stored_Payment::NEEDS_REVIEW === $payment->status && in_array( $payment->reason, array( Payment_Matcher::UNKNOWN_SYMBOL, Payment_Matcher::PARTIAL ), true ) )
			)
		);
	}

	/**
	 * A payment.
	 *
	 * @param int $id The id.
	 */
	public function find( int $id ): ?Stored_Payment {
		return $this->payments[ $id ] ?? null;
	}

	/**
	 * The order with a symbol.
	 *
	 * @param string $variable_symbol The symbol.
	 */
	public function order_for_symbol( string $variable_symbol ): ?Payable_Order {
		foreach ( $this->order_data as $id => $data ) {
			$order = $this->orders->orders[ $id ] ?? null;

			if ( $variable_symbol === $data['symbol'] && null !== $order ) {
				return new Payable_Order( $order, new Money( $data['total'], Currency::czk() ) );
			}
		}

		return null;
	}

	/**
	 * Sum of other partial payments.
	 *
	 * @param int $order_id The order.
	 * @param int $except   The payment left out.
	 */
	public function partial_total( int $order_id, int $except ): int {
		$sum = 0;

		foreach ( $this->payments as $payment ) {
			if ( $payment->id !== $except && $order_id === $payment->order_id && Payment_Matcher::PARTIAL === $payment->reason && Stored_Payment::NEEDS_REVIEW === $payment->status ) {
				$sum += $payment->amount->minor_amount();
			}
		}

		return $sum;
	}

	/**
	 * Changes a payment.
	 *
	 * @param Stored_Payment    $payment  The payment.
	 * @param string            $status   The status.
	 * @param string|null       $reason   The reason.
	 * @param int|null          $order_id The order.
	 * @param int|null          $actor    The user.
	 * @param string|null       $note     The note.
	 * @param DateTimeImmutable $now      The time.
	 *
	 * @throws Concurrent_Modification If stale.
	 */
	public function mark( Stored_Payment $payment, string $status, ?string $reason, ?int $order_id, ?int $actor, ?string $note, DateTimeImmutable $now ): void {
		$current = $this->payments[ $payment->id ] ?? null;

		if ( null === $current || $current->status !== $payment->status || $current->reason !== $payment->reason ) {
			throw new Concurrent_Modification( 'Stale.' );
		}

		$this->payments[ $payment->id ] = new Stored_Payment( $payment->id, $payment->amount, $payment->variable_symbol, $status, $reason, $order_id );
		$this->notes[ $payment->id ]    = array(
			'actor' => $actor,
			'note'  => $note,
		);
	}

	/**
	 * Matches partial payments.
	 *
	 * @param int $order_id The order.
	 */
	public function match_partials( int $order_id ): void {
		foreach ( $this->payments as $id => $payment ) {
			if ( $order_id === $payment->order_id && Payment_Matcher::PARTIAL === $payment->reason && Stored_Payment::NEEDS_REVIEW === $payment->status ) {
				$this->payments[ $id ] = new Stored_Payment( $id, $payment->amount, $payment->variable_symbol, Stored_Payment::MATCHED, null, $order_id );
			}
		}
	}

	/**
	 * Status and reason of every payment.
	 *
	 * @return array<int, string>
	 */
	public function states(): array {
		return array_map( static fn ( Stored_Payment $payment ): string => $payment->status . ( null === $payment->reason ? '' : ':' . $payment->reason ), $this->payments );
	}
}

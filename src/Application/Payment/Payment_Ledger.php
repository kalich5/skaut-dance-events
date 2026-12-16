<?php
/**
 * Contains the Payment_Ledger interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use DateTimeImmutable;
use SkautDance\Events\Application\Concurrent_Modification;

/**
 * The imported payments of the current site, as matching and review use them (ADR-0029).
 */
interface Payment_Ledger {

	/**
	 * Payments to (re)try automatically: unmatched, unknown symbol and partial, oldest first.
	 *
	 * @param int $limit The batch size.
	 *
	 * @return list<Stored_Payment>
	 */
	public function candidates( int $limit ): array;

	/**
	 * A payment.
	 *
	 * @param int $id The payment.
	 */
	public function find( int $id ): ?Stored_Payment;

	/**
	 * The order with a variable symbol, with its total.
	 *
	 * @param string $variable_symbol The symbol.
	 */
	public function order_for_symbol( string $variable_symbol ): ?Payable_Order;

	/**
	 * The sum in minor units of the order's partial payments other than one.
	 *
	 * @param int $order_id The order.
	 * @param int $except   The payment left out.
	 */
	public function partial_total( int $order_id, int $except ): int;

	/**
	 * Changes a payment's status; a plain statement, so it can run inside an order change.
	 *
	 * @param Stored_Payment    $payment  The payment as loaded; its status must still be current.
	 * @param string            $status   The new status.
	 * @param string|null       $reason   The review reason.
	 * @param int|null          $order_id The linked order.
	 * @param int|null          $actor    The user, null for automatic matching.
	 * @param string|null       $note     The note.
	 * @param DateTimeImmutable $now      The current time.
	 *
	 * @throws Concurrent_Modification If the payment changed since it was loaded.
	 */
	public function mark( Stored_Payment $payment, string $status, ?string $reason, ?int $order_id, ?int $actor, ?string $note, DateTimeImmutable $now ): void;

	/**
	 * Marks the order's partial payments as matched.
	 *
	 * @param int $order_id The order.
	 */
	public function match_partials( int $order_id ): void;
}

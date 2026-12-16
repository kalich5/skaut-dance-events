<?php
/**
 * Contains the In_Memory_Order_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Order;

use DateTimeImmutable;
use LogicException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Order\Order;
use SkautDance\Events\Application\Order\Order_Change;
use SkautDance\Events\Application\Order\Order_Repository;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Reservation\Reservation;

/**
 * Orders in memory for unit tests; checkout is tested against the database.
 */
final class In_Memory_Order_Repository implements Order_Repository {

	/**
	 * The orders by id.
	 *
	 * @var array<int, Order>
	 */
	public array $orders = array();

	/**
	 * The stored changes by order id.
	 *
	 * @var array<int, list<Order_Change>>
	 */
	public array $history = array();

	/**
	 * Events that keep unpaid orders.
	 *
	 * @var list<int>
	 */
	public array $keep_unpaid = array();

	/**
	 * Detail changes by order.
	 *
	 * @var array<int, array{customer: Customer|null, attendees: array<int, string|null>}>
	 */
	public array $details = array();

	/**
	 * Not supported.
	 *
	 * @param Reservation       $reservation The reservation.
	 * @param Customer          $customer    The buyer.
	 * @param array<mixed>      $tickets     The tickets.
	 * @param Money             $total       The total.
	 * @param DateTimeImmutable $due_at      The deadline.
	 * @param DateTimeImmutable $now         The time.
	 *
	 * @throws LogicException Always.
	 */
	public function place( Reservation $reservation, Customer $customer, array $tickets, Money $total, DateTimeImmutable $due_at, DateTimeImmutable $now ): Placed_Order {
		throw new LogicException( 'Not supported.' );
	}

	/**
	 * Adds an order.
	 *
	 * @param int          $id       The id.
	 * @param Order_Status $status   The status.
	 * @param string       $due_at   The deadline.
	 * @param int          $event_id The event.
	 */
	public function add( int $id, Order_Status $status, string $due_at, int $event_id = 1 ): void {
		$this->orders[ $id ] = new Order( $id, $event_id, $status, new DateTimeImmutable( $due_at ), 1 );
	}

	/**
	 * An order.
	 *
	 * @param int $id The id.
	 */
	public function find( int $id ): ?Order {
		return $this->orders[ $id ] ?? null;
	}

	/**
	 * Saves a change.
	 *
	 * @param Order                   $order  The order.
	 * @param Order_Change            $change The change.
	 * @param DateTimeImmutable       $now    The time.
	 * @param (callable(): void)|null $within More statements in the same transaction.
	 *
	 * @throws Concurrent_Modification If the version is stale.
	 */
	public function change( Order $order, Order_Change $change, DateTimeImmutable $now, ?callable $within = null ): void {
		if ( ( $this->orders[ $order->id ] ?? null )?->version !== $order->version ) {
			throw new Concurrent_Modification( 'Stale.' );
		}

		$this->orders[ $order->id ]    = new Order( $order->id, $order->event_id, $change->target, $change->due_at, $order->version + 1 );
		$this->history[ $order->id ][] = $change;

		if ( null !== $within ) {
			$within();
		}
	}

	/**
	 * Records detail changes.
	 *
	 * @param int                     $order_id  The order.
	 * @param Customer|null           $customer  The contact.
	 * @param array<int, string|null> $attendees The names.
	 */
	public function update_details( int $order_id, ?Customer $customer, array $attendees ): void {
		$this->details[ $order_id ] = array(
			'customer'  => $customer,
			'attendees' => $attendees,
		);
	}

	/**
	 * Orders to expire.
	 *
	 * @param DateTimeImmutable $now          The time.
	 * @param DateTimeImmutable $grace_cutoff The grace cutoff.
	 * @param int               $limit        The batch size.
	 *
	 * @return list<Order>
	 */
	public function expiring( DateTimeImmutable $now, DateTimeImmutable $grace_cutoff, int $limit ): array {
		return array_slice(
			array_values(
				array_filter(
					$this->orders,
					fn( Order $order ): bool => ( Order_Status::Pending_Payment === $order->status && $order->due_at <= $now )
						|| ( Order_Status::Overdue === $order->status && $order->due_at <= $grace_cutoff && ! in_array( $order->event_id, $this->keep_unpaid, true ) )
				)
			),
			0,
			$limit
		);
	}
}

<?php
/**
 * Contains the Order_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use DateTimeImmutable;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Invalid_Order;
use SkautDance\Events\Domain\Order\Invalid_Order_Transition;
use SkautDance\Events\Domain\Order\Order_Status;

/**
 * The order lifecycle (requirement 06, ADR-0006, ADR-0025). Who may call the admin transitions is checked
 * by the admin layer (`Capability::Manage_Orders`), like the other services.
 */
final class Order_Service {

	public const GRACE = '-24 hours';

	public const BATCH = 100;

	/**
	 * Constructs the service.
	 *
	 * @param Order_Repository $orders The orders.
	 * @param Clock            $clock  The clock.
	 */
	public function __construct( private readonly Order_Repository $orders, private readonly Clock $clock ) {}

	/**
	 * Cancels an order; its seats are released. Paid orders too (any refund happens outside the plugin).
	 *
	 * @param int     $id      The order.
	 * @param int     $version The version the admin saw.
	 * @param int     $actor   The WordPress user.
	 * @param ?string $note    An optional note.
	 *
	 * @throws Invalid_Order_Transition If the order is already cancelled.
	 */
	public function cancel( int $id, int $version, int $actor, ?string $note = null ): void {
		$order = $this->load( $id, $version );

		$this->orders->change( $order, new Order_Change( $order->status->transition_to( Order_Status::Cancelled ), $order->due_at, $actor, Order_Change::ADMIN_CANCEL, $note ), $this->clock->now() );
	}

	/**
	 * Marks an unpaid order paid.
	 *
	 * @param int     $id      The order.
	 * @param int     $version The version the admin saw.
	 * @param int     $actor   The WordPress user.
	 * @param ?string $note    An optional note.
	 *
	 * @throws Invalid_Order_Transition If the order is paid or cancelled.
	 */
	public function mark_paid( int $id, int $version, int $actor, ?string $note = null ): void {
		$order = $this->load( $id, $version );

		$this->orders->change( $order, new Order_Change( $order->status->transition_to( Order_Status::Paid ), $order->due_at, $actor, Order_Change::PAID, $note ), $this->clock->now() );
	}

	/**
	 * Moves the payment deadline of an unpaid order; an overdue order is pending again.
	 *
	 * @param int               $id      The order.
	 * @param int               $version The version the admin saw.
	 * @param int               $actor   The WordPress user.
	 * @param DateTimeImmutable $due_at  The new deadline, in the future.
	 *
	 * @throws Invalid_Order            If the deadline is not in the future.
	 * @throws Invalid_Order_Transition If the order is paid or cancelled.
	 */
	public function extend( int $id, int $version, int $actor, DateTimeImmutable $due_at ): void {
		$now = $this->clock->now();

		if ( $due_at <= $now ) {
			throw new Invalid_Order( 'due_at', 'invalid' );
		}

		$order  = $this->load( $id, $version );
		$target = Order_Status::Overdue === $order->status ? Order_Status::Pending_Payment : $order->status;

		if ( Order_Status::Pending_Payment !== $target ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Enum arguments, not output.
			throw new Invalid_Order_Transition( $order->status, Order_Status::Pending_Payment );
		}

		$this->orders->change( $order, new Order_Change( $target, $due_at, $actor, Order_Change::DEADLINE_EXTENDED ), $now );
	}

	/**
	 * Moves unpaid orders of the current site: past the deadline → Overdue; past the grace period →
	 * Cancelled, unless the event keeps them. An order changed meanwhile (e.g. paid) is skipped.
	 *
	 * @return int The number of orders changed.
	 */
	public function expire(): int {
		$now     = $this->clock->now();
		$changed = 0;

		foreach ( $this->orders->expiring( $now, $now->modify( self::GRACE ), self::BATCH ) as $order ) {
			$change = Order_Status::Pending_Payment === $order->status
				? new Order_Change( Order_Status::Overdue, $order->due_at, null, Order_Change::DEADLINE_PASSED )
				: new Order_Change( Order_Status::Cancelled, $order->due_at, null, Order_Change::GRACE_EXPIRED );

			try {
				$this->orders->change( $order, $change, $now );
				++$changed;
			} catch ( Concurrent_Modification ) {
				continue;
			}
		}

		return $changed;
	}

	/**
	 * Changes the buyer contact and attendee names; recorded in the history without the old values.
	 *
	 * @param int                $id        The order.
	 * @param int                $version   The version the admin saw.
	 * @param int                $actor     The WordPress user.
	 * @param Customer|null      $customer  The new contact, null to keep it.
	 * @param array<int, string> $attendees Attendee name by order item id; empty clears it.
	 *
	 * @throws Invalid_Order If an attendee name is too long.
	 */
	public function update_details( int $id, int $version, int $actor, ?Customer $customer, array $attendees ): void {
		$names = array();

		foreach ( $attendees as $item => $name ) {
			$name = trim( $name );

			if ( mb_strlen( $name ) > Customer::MAX_NAME ) {
				throw new Invalid_Order( 'attendees.' . $item, 'too_long' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A field name for code, never printed.
			}

			$names[ $item ] = '' === $name ? null : $name;
		}

		$order = $this->load( $id, $version );

		$this->orders->change(
			$order,
			new Order_Change( $order->status, $order->due_at, $actor, Order_Change::DETAILS_CHANGED ),
			$this->clock->now(),
			fn () => $this->orders->update_details( $order->id, $customer, $names )
		);
	}

	/**
	 * Loads an order at the version the caller saw.
	 *
	 * @param int $id      The order.
	 * @param int $version The version.
	 *
	 * @throws Not_Found               If there is no such order.
	 * @throws Concurrent_Modification If it changed meanwhile.
	 */
	private function load( int $id, int $version ): Order {
		$order = $this->orders->find( $id );

		if ( null === $order ) {
			throw new Not_Found( 'Order not found.' );
		}

		if ( $order->version !== $version ) {
			throw new Concurrent_Modification( 'The order was changed in the meantime.' );
		}

		return $order;
	}
}

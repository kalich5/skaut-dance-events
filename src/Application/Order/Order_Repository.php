<?php
/**
 * Contains the Order_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use DateTimeImmutable;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Reservation\Reservation;

/**
 * Stores orders (ADR-0024).
 */
interface Order_Repository {

	/**
	 * Turns a reservation into a Pending Payment order in one transaction: takes the next variable symbol of the
	 * site and year, stores the order, its tickets and sold seats, and deletes the reservation.
	 *
	 * @param Reservation        $reservation The reservation, still active.
	 * @param Customer           $customer    The buyer.
	 * @param list<Order_Ticket> $tickets     The tickets, priced by the server.
	 * @param Money              $total       Their sum.
	 * @param DateTimeImmutable  $due_at      The payment deadline.
	 * @param DateTimeImmutable  $now         The current time; also the consent time.
	 *
	 * @throws Not_Found  If the reservation has expired.
	 * @throws Seat_Taken If a seat is no longer held by it or was sold meanwhile.
	 */
	public function place( Reservation $reservation, Customer $customer, array $tickets, Money $total, DateTimeImmutable $due_at, DateTimeImmutable $now ): Placed_Order;

	/**
	 * An order of the current site.
	 *
	 * @param int $id The order id.
	 */
	public function find( int $id ): ?Order;

	/**
	 * Saves a status change with its history row in one transaction; a cancelled order releases its seats.
	 *
	 * @param Order                   $order  The order as loaded; its version must still be current.
	 * @param Order_Change            $change The change.
	 * @param DateTimeImmutable       $now    The current time.
	 * @param (callable(): void)|null $within More plain statements in the same transaction, e.g. linking payments.
	 *
	 * @throws Concurrent_Modification If the order changed since it was loaded.
	 */
	public function change( Order $order, Order_Change $change, DateTimeImmutable $now, ?callable $within = null ): void;

	/**
	 * Replaces the buyer contact and attendee names; plain statements, run inside change().
	 *
	 * @param int                     $order_id  The order.
	 * @param Customer|null           $customer  The new contact, null to keep it.
	 * @param array<int, string|null> $attendees Attendee name by order item id; null clears it.
	 */
	public function update_details( int $order_id, ?Customer $customer, array $attendees ): void;

	/**
	 * Unpaid orders the expiry job must move: Pending Payment past the deadline, and Overdue past the grace
	 * period of events that cancel unpaid orders automatically.
	 *
	 * @param DateTimeImmutable $now          The current time.
	 * @param DateTimeImmutable $grace_cutoff Overdue orders due at or before this are past the grace period.
	 * @param int               $limit        The batch size.
	 *
	 * @return list<Order>
	 */
	public function expiring( DateTimeImmutable $now, DateTimeImmutable $grace_cutoff, int $limit ): array;
}

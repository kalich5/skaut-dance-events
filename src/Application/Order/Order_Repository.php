<?php
/**
 * Contains the Order_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use DateTimeImmutable;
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
}

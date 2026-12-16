<?php
/**
 * Contains the Checkout_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Payment\Payment_Provider;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Invalid_Order;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Domain\Reservation\Reservation_Item;
use SkautDance\Events\Domain\Ticket\Price_Calculator;
use SkautDance\Events\Domain\Ticket\Priced_Line;
use SkautDance\Events\Domain\Ticket\Ticket_Selection;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;

/**
 * Guest checkout (requirement 06, ADR-0024): checks the reservation and the sales again, prices every ticket on the
 * server and lets the repository create the order atomically.
 */
final class Checkout_Service {

	public const DUE = '+3 days';

	/**
	 * Constructs the service.
	 *
	 * @param Reservation_Service    $reservations The reservations.
	 * @param Public_Hall_Map        $maps         The public read model.
	 * @param Ticket_Type_Repository $types        The ticket types.
	 * @param Order_Repository       $orders       The orders.
	 * @param Clock                  $clock        The clock.
	 * @param Payment_Provider       $payments     How orders are paid.
	 */
	public function __construct(
		private readonly Reservation_Service $reservations,
		private readonly Public_Hall_Map $maps,
		private readonly Ticket_Type_Repository $types,
		private readonly Order_Repository $orders,
		private readonly Clock $clock,
		private readonly Payment_Provider $payments
	) {}

	/**
	 * Creates the order of a reservation.
	 *
	 * @param string                $token     The reservation token.
	 * @param Customer              $customer  The buyer.
	 * @param array<string, string> $attendees Optional attendee names: seat key, or `<item>-<n>` for the n-th
	 *                                         standing ticket of an item.
	 * @param bool                  $consent   Whether the buyer agreed to the processing of their data.
	 *
	 * Throws Not_Found for an unknown or expired reservation and Seat_Taken when a seat was lost.
	 *
	 * Throws Invalid_Order when a name is too long.
	 *
	 * @throws Invalid_Order       If consent is missing or the reservation is empty.
	 * @throws Invalid_Reservation If the event or a type is no longer on sale.
	 * @throws Not_Found           If the event is no longer public.
	 */
	public function checkout( string $token, Customer $customer, array $attendees, bool $consent ): Placed_Order {
		if ( ! $consent ) {
			throw new Invalid_Order( 'consent', 'required' );
		}

		$reservation = $this->reservations->get( $token );

		if ( array() === $reservation->items ) {
			// The cleanup may have deleted it between the two reads: then it is gone (Not_Found), not empty.
			$this->reservations->get( $token );

			throw new Invalid_Order( 'items', 'required' );
		}

		$map = $this->maps->for_event( $reservation->event_id->value() ) ?? throw new Not_Found();
		$now = $this->clock->now();

		if ( Sales_State::Open !== $map->sales ) {
			throw new Invalid_Reservation( 'not_on_sale' );
		}

		$tickets = array();
		$lines   = array();

		foreach ( $reservation->items as $item ) {
			$type = $this->types->find( new Ticket_Type_Id( $item->ticket_type_id ) );

			if ( null === $type || ! $type->is_on_sale( $map->event, $now ) ) {
				throw new Invalid_Reservation( 'not_on_sale' );
			}

			$line    = Price_Calculator::line( new Ticket_Selection( $type, $item->quantity, $item->whole_table ) );
			$lines[] = $line;
			$tickets = array_merge( $tickets, self::tickets( $item, $type->data->name, $line, $attendees ) );
		}

		$order = $this->orders->place( $reservation, $customer, $tickets, Price_Calculator::total( $lines ), $now->modify( self::DUE ), $now );

		return new Placed_Order( $order->id, $order->variable_symbol, $order->status, $order->total, $order->due_at, $this->payments->instructions( $order, $map->event->data->name ) );
	}

	/**
	 * The tickets of one reservation item, each with its price and optional attendee name.
	 *
	 * @param Reservation_Item      $item      The item.
	 * @param string                $type_name The type name.
	 * @param Priced_Line           $line      Its price.
	 * @param array<string, string> $attendees The attendee names.
	 *
	 * @return list<Order_Ticket>
	 *
	 * @throws Invalid_Order If a name is too long.
	 */
	private static function tickets( Reservation_Item $item, string $type_name, Priced_Line $line, array $attendees ): array {
		$tickets = array();

		foreach ( Price_Calculator::per_ticket( $line ) as $index => $price ) {
			$seat = $item->seats[ $index ] ?? null;
			$key  = $seat ?? $item->id . '-' . ( $index + 1 );
			$name = trim( $attendees[ $key ] ?? '' );

			if ( mb_strlen( $name ) > Customer::MAX_NAME ) {
				throw new Invalid_Order( 'attendees.' . $key, 'too_long' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A field name for code, never printed.
			}

			$tickets[] = new Order_Ticket( $item->ticket_type_id, $type_name, $seat, $item->whole_table ? $item->object_id : null, $price, '' === $name ? null : $name );
		}

		return $tickets;
	}
}

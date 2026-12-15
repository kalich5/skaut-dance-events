<?php
/**
 * Contains the Reservation_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Reservation;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Frontend\Hall_Map;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Ticket\Ticket_Type_Repository;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Domain\Reservation\Reservation;
use SkautDance\Events\Domain\Reservation\Reservation_Token;
use SkautDance\Events\Domain\Ticket\Price_Calculator;
use SkautDance\Events\Domain\Ticket\Priced_Line;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Selection;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;

/**
 * Reservation use cases for visitors (requirement 07, ADR-0022). Everything is checked on the server against the
 * public map, so a reservation can only hold what the public can buy right now. Unknown, expired and foreign
 * tokens are all Not_Found.
 */
final class Reservation_Service {

	/**
	 * Constructs the service.
	 *
	 * @param Public_Hall_Map        $maps         The public read model, which already counts holds.
	 * @param Reservation_Repository $reservations The reservations.
	 * @param Ticket_Type_Repository $types        The ticket types, for quotes.
	 * @param Clock                  $clock        The clock.
	 */
	public function __construct(
		private readonly Public_Hall_Map $maps,
		private readonly Reservation_Repository $reservations,
		private readonly Ticket_Type_Repository $types,
		private readonly Clock $clock
	) {}

	/**
	 * Starts an empty reservation; the plain token is returned only here.
	 *
	 * @param int $event_id The event.
	 *
	 * Throws Invalid_Reservation when tickets of the event are not on sale.
	 *
	 * @throws Not_Found If the event does not exist or is not public.
	 *
	 * @return array{token: string, reservation: Reservation}
	 */
	public function create( int $event_id ): array {
		$map   = $this->on_sale( $event_id );
		$token = Reservation_Token::generate();
		$now   = $this->clock->now();

		$this->reservations->create( $map->event->id ?? throw new Not_Found(), (string) Reservation_Token::hash( $token ), $now->modify( Reservation::DURATION ), $now );

		return array(
			'token'       => $token,
			'reservation' => $this->get( $token ),
		);
	}

	/**
	 * The reservation of a token.
	 *
	 * @param string $token The token from the client.
	 *
	 * @throws Not_Found If there is no such active reservation.
	 */
	public function get( string $token ): Reservation {
		$hash = Reservation_Token::hash( $token );

		return ( null === $hash ? null : $this->reservations->find( $hash, $this->clock->now() ) ) ?? throw new Not_Found();
	}

	/**
	 * Holds one seat.
	 *
	 * @param string $token    The token.
	 * @param string $seat_key The seat.
	 *
	 * Throws Not_Found for an unknown reservation and Seat_Taken when another reservation holds the seat.
	 *
	 * @throws Invalid_Reservation If the seat is not for sale or a limit is reached.
	 */
	public function add_seat( string $token, string $seat_key ): Reservation {
		$reservation = $this->get( $token );
		$map         = $this->on_sale( $reservation->event_id->value() );
		$seat        = $map->seats[ $seat_key ] ?? null;

		if ( null === $seat ) {
			throw new Invalid_Reservation( 'not_on_sale' );
		}

		return $this->hold( $token, $reservation, $map, $seat['type'], $seat_key, false, array( $seat_key ) );
	}

	/**
	 * Holds every seat of a table, or none (ADR-0004).
	 *
	 * @param string $token     The token.
	 * @param string $object_id The table's object ID.
	 *
	 * Throws Not_Found for an unknown reservation and Seat_Taken when another reservation holds one of the seats.
	 *
	 * @throws Invalid_Reservation If it is not a table, a seat is not for sale or a limit is reached.
	 */
	public function add_table( string $token, string $object_id ): Reservation {
		$reservation = $this->get( $token );
		$map         = $this->on_sale( $reservation->event_id->value() );
		$keys        = array();

		foreach ( $map->all_seats as $seat ) {
			if ( $seat->object_id === $object_id && null !== $seat->table_number ) {
				$keys[] = $seat->key;
			}
		}

		if ( array() === $keys ) {
			throw new Invalid_Reservation( 'not_a_table' );
		}

		$types = array();

		foreach ( $keys as $key ) {
			if ( ! isset( $map->seats[ $key ] ) ) {
				throw new Invalid_Reservation( 'not_on_sale' );
			}

			$types[ spl_object_id( $map->seats[ $key ]['type'] ) ] = $map->seats[ $key ]['type'];
		}

		// All seats of a table share one type (ADR-0019); anything else is not sold as a table.
		if ( 1 !== count( $types ) ) {
			throw new Invalid_Reservation( 'not_on_sale' );
		}

		return $this->hold( $token, $reservation, $map, reset( $types ), $object_id, true, $keys );
	}

	/**
	 * Holds standing tickets of one type.
	 *
	 * @param string $token    The token.
	 * @param int    $type_id  The standing ticket type.
	 * @param int    $quantity The number of tickets.
	 *
	 * Throws Not_Found for an unknown reservation.
	 *
	 * @throws Invalid_Reservation If the type is not for sale, the quantity is invalid or a limit is reached.
	 */
	public function add_standing( string $token, int $type_id, int $quantity ): Reservation {
		if ( $quantity < 1 ) {
			throw new Invalid_Reservation( 'quantity' );
		}

		$reservation = $this->get( $token );
		$map         = $this->on_sale( $reservation->event_id->value() );

		foreach ( $map->types as $type ) {
			if ( $type->id?->value() === $type_id && Ticket_Kind::Standing === $type->data->kind && $type->is_on_sale( $map->event, $this->clock->now() ) ) {
				return $this->hold( $token, $reservation, $map, $type, null, false, array(), $quantity );
			}
		}

		throw new Invalid_Reservation( 'not_on_sale' );
	}

	/**
	 * Removes an item and releases what it holds.
	 *
	 * @param string $token   The token.
	 * @param int    $item_id The item.
	 *
	 * @throws Not_Found If the reservation or the item does not exist.
	 */
	public function remove_item( string $token, int $item_id ): Reservation {
		if ( ! $this->reservations->remove_item( $this->get( $token ), $item_id ) ) {
			throw new Not_Found();
		}

		return $this->get( $token );
	}

	/**
	 * Releases the whole reservation.
	 *
	 * @param string $token The token.
	 *
	 * @throws Not_Found If the reservation does not exist.
	 */
	public function release( string $token ): void {
		$this->reservations->delete( $this->get( $token ) );
	}

	/**
	 * Current prices of the items, for display only: checkout prices again (ADR-0003).
	 * Items of a type that no longer exists are left out.
	 *
	 * @param Reservation $reservation The reservation.
	 *
	 * @return array{lines: array<int, Priced_Line>, total: Money|null} Item ID => line; null total when empty.
	 */
	public function quote( Reservation $reservation ): array {
		$lines = array();
		$total = null;

		foreach ( $reservation->items as $item ) {
			$type = $this->types->find( new Ticket_Type_Id( $item->ticket_type_id ) );

			if ( null !== $type ) {
				$line               = Price_Calculator::line( new Ticket_Selection( $type, $item->quantity, $item->whole_table ) );
				$lines[ $item->id ] = $line;
				$total              = null === $total ? $line->total : $total->add( $line->total );
			}
		}

		return array(
			'lines' => $lines,
			'total' => $total,
		);
	}

	/**
	 * The map of an event whose tickets are on sale now.
	 *
	 * @param int $event_id The event.
	 *
	 * @throws Not_Found           If the event does not exist or is not public.
	 * @throws Invalid_Reservation If sales are not open.
	 */
	private function on_sale( int $event_id ): Hall_Map {
		$map = $this->maps->for_event( $event_id ) ?? throw new Not_Found();

		if ( Sales_State::Open !== $map->sales ) {
			throw new Invalid_Reservation( 'not_on_sale' );
		}

		return $map;
	}

	/**
	 * Stores an item after the checks that need the map; the repository checks the limits atomically.
	 *
	 * @param string       $token       The token.
	 * @param Reservation  $reservation The reservation.
	 * @param Hall_Map     $map         The map.
	 * @param Ticket_Type  $type        The type.
	 * @param string|null  $object_id   The seat key or table; null for standing tickets.
	 * @param bool         $whole_table Whether it is a whole table.
	 * @param list<string> $seats       The seats.
	 * @param int|null     $quantity    The standing tickets; null = one per seat.
	 *
	 * The repository throws Seat_Taken when a seat is held and Not_Found when the reservation has expired.
	 *
	 * @throws Invalid_Reservation If the type is not on sale or a limit is reached.
	 */
	private function hold( string $token, Reservation $reservation, Hall_Map $map, Ticket_Type $type, ?string $object_id, bool $whole_table, array $seats, ?int $quantity = null ): Reservation {
		$now = $this->clock->now();

		if ( ! $type->is_on_sale( $map->event, $now ) || null === $type->id ) {
			throw new Invalid_Reservation( 'not_on_sale' );
		}

		$this->reservations->add_item(
			$reservation,
			$type->id->value(),
			$object_id,
			$whole_table,
			$seats,
			$quantity ?? count( $seats ),
			$map->event->data->max_tickets,
			Ticket_Kind::Standing === $type->data->kind ? $type->data->capacity : null,
			$now
		);

		return $this->get( $token );
	}
}

<?php
/**
 * Contains the Hall_Map_Json class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Frontend\Hall_Map;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;

/**
 * The public JSON shapes of a hall map (`docs/API.md`, ADR-0021). Only what the public map shows; never event notes.
 */
final class Hall_Map_Json {

	/**
	 * The body of `GET /events/{id}/hall`: event, layout, public types and seats.
	 *
	 * @param Hall_Map $map The map.
	 *
	 * @return array<string, mixed>
	 */
	public static function hall( Hall_Map $map ): array {
		$event = $map->event;
		$types = array();
		$seats = array();

		foreach ( $map->types as $type ) {
			$types[] = array(
				'id'          => (int) $type->id?->value(),
				'name'        => $type->data->name,
				'description' => $type->data->description,
				'kind'        => $type->data->kind->value,
				'price'       => self::money( $type->data->price ),
				'table_price' => null === $type->data->table_price ? null : self::money( $type->data->table_price ),
				'capacity'    => Ticket_Kind::Standing === $type->data->kind ? $type->data->capacity : null,
			);
		}

		foreach ( $map->all_seats as $seat ) {
			$seats[] = array(
				'key'          => $seat->key,
				'object_id'    => $seat->object_id,
				'table_number' => $seat->table_number,
				'seat_number'  => $seat->seat_number,
				'row'          => $seat->row,
				'label'        => $seat->label,
				'ticket_type'  => isset( $map->seats[ $seat->key ] ) ? (int) $map->seats[ $seat->key ]['type']->id?->value() : null,
			);
		}

		return array(
			'event'        => array(
				'id'          => (int) $event->id?->value(),
				'name'        => $event->data->name,
				'venue'       => $event->data->venue,
				'starts_at'   => self::time( $event->data->starts_at ),
				'ends_at'     => self::time( $event->data->ends_at ),
				'sales_start' => self::time( $event->data->sales_start ),
				'sales_end'   => self::time( $event->data->sales_end ),
				'sales'       => $map->sales->value,
			),
			'hall'         => $map->layout?->to_array(),
			'ticket_types' => $types,
			'seats'        => $seats,
		);
	}

	/**
	 * The body of `GET /events/{id}/availability`: the live part, small enough to poll.
	 *
	 * @param Hall_Map $map The map.
	 *
	 * @return array{sales: string, seats: object, ticket_types: list<array{id: int, available: int}>}
	 */
	public static function availability( Hall_Map $map ): array {
		$types = array();

		foreach ( $map->available as $id => $count ) {
			$types[] = array(
				'id'        => $id,
				'available' => $count,
			);
		}

		return array(
			'sales'        => $map->sales->value,
			// An object even when empty, so clients always get a key → state map.
			'seats'        => (object) array_map( static fn( array $seat ): string => $seat['reserved'] ? 'reserved' : ( $seat['available'] ? 'available' : 'unavailable' ), $map->seats ),
			'ticket_types' => $types,
		);
	}

	/**
	 * Money as exact minor units (ADR-0012).
	 *
	 * @param Money $money The amount.
	 *
	 * @return array{amount: int, currency: string}
	 */
	private static function money( Money $money ): array {
		return array(
			'amount'   => $money->minor_amount(),
			'currency' => $money->currency()->code(),
		);
	}

	/**
	 * A time as ISO 8601 in UTC, or null.
	 *
	 * @param DateTimeImmutable|null $time The time.
	 */
	private static function time( ?DateTimeImmutable $time ): ?string {
		return $time?->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}
}

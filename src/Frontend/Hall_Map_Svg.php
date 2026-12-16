<?php
/**
 * Contains the Hall_Map_Svg class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Frontend;

use SkautDance\Events\Application\Frontend\Hall_Map;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Domain\Hall\Table_Seats;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;

/**
 * The public SVG drawing of a hall with the state of every seat. Colours come from CSS; the state is also told by
 * the outline, a cross and the seat title. While sales are open, seats of public types and whole tables with a
 * table price are buttons for the view script (ADR-0023). All values are escaped.
 */
final class Hall_Map_Svg {

	/**
	 * The SVG markup, or '' when the event has no hall.
	 *
	 * @param Hall_Map              $map    The map.
	 * @param array<string, string> $labels The state labels, keyed `available`, `reserved` and `unavailable`.
	 */
	public static function render( Hall_Map $map, array $labels ): string {
		if ( null === $map->layout ) {
			return '';
		}

		$id        = wp_unique_id( 'sde-hall-map-' );
		$available = count( array_filter( $map->seats, static fn( array $seat ): bool => $seat['available'] ) );
		$svg       = sprintf(
			// A group, not an image, when selectable: children of role="img" are hidden from assistive technology.
			'<svg class="sde-hall-map__svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" role="%6$s" aria-labelledby="%3$s-title %3$s-desc"><title id="%3$s-title">%4$s</title><desc id="%3$s-desc">%5$s</desc>',
			$map->layout->width(),
			$map->layout->height(),
			esc_attr( $id ),
			/* translators: %s: event name */
			esc_html( sprintf( __( 'Hall map of %s', 'skaut-dance-events' ), $map->event->data->name ) ),
			esc_html(
				sprintf(
					/* translators: %d: number of seats */
					_n( '%d seat is available now. The table lists the ticket types and prices.', '%d seats are available now. The table lists the ticket types and prices.', $available, 'skaut-dance-events' ),
					$available
				) . ( Sales_State::Open === $map->sales ? ' ' . __( 'Move between seats with the arrow keys and select with Enter or Space.', 'skaut-dance-events' ) : '' )
			),
			Sales_State::Open === $map->sales ? 'group' : 'img'
		);

		foreach ( $map->layout->objects() as $object ) {
			$svg .= self::object( $object, $map, $labels );
		}

		return $svg . '</svg>';
	}

	/**
	 * One object, rotated around its centre.
	 *
	 * @param array<string, mixed>  $object The canonical object.
	 * @param Hall_Map              $map    The map.
	 * @param array<string, string> $labels The state labels.
	 */
	private static function object( array $object, Hall_Map $map, array $labels ): string {
		$type   = self::text( $object, 'type' );
		$id     = self::text( $object, 'id' );
		$x      = self::int( $object, 'x' );
		$y      = self::int( $object, 'y' );
		$width  = self::int( $object, 'width' );
		$height = self::int( $object, 'height' );
		$cx     = $x + intdiv( $width, 2 );
		$cy     = $y + intdiv( $height, 2 );

		if ( 'seat' === $type ) {
			$label = trim( self::text( $object, 'row' ) . ' ' . self::text( $object, 'label' ) );
			/* translators: %s: seat label */
			$inner = self::seat( $map, $labels, $id, $cx, $cy, intdiv( min( $width, $height ), 2 ), sprintf( __( 'Seat %s', 'skaut-dance-events' ), $label ) ) . self::caption( $label, $cx, $cy, $height );
		} else {
			$text  = 'table' === $type ? self::text( $object, 'number' ) : self::text( $object, 'label' === $type ? 'text' : 'label' );
			$inner = self::shape( $object, $type, $x, $y, $width, $height ) . self::caption( $text, $cx, $cy, $height );
		}

		if ( 'table' === $type ) {
			$inner = self::whole_table( $object, $map, $inner );

			foreach ( Table_Seats::of( $object ) as $seat ) {
				if ( $seat['enabled'] ) {
					/* translators: 1: table number, 2: seat label */
					$name   = sprintf( __( 'Table %1$s, seat %2$s', 'skaut-dance-events' ), self::text( $object, 'number' ), $seat['label'] );
					$inner .= self::seat( $map, $labels, $id . ':' . $seat['number'], $seat['x'], $seat['y'], intdiv( Table_Seats::SEAT_SIZE, 2 ), $name );
				}
			}
		}

		return sprintf(
			'<g class="sde-hall-map__object sde-hall-map__object--%s" transform="rotate(%d %d %d)">%s</g>',
			esc_attr( str_replace( '_', '-', $type ) ),
			self::int( $object, 'rotation' ),
			$cx,
			$cy,
			$inner
		);
	}

	/**
	 * The table body as a "whole table" button while sales are open and every seat has the same type with a table price.
	 *
	 * @param array<string, mixed> $object The canonical table.
	 * @param Hall_Map             $map    The map.
	 * @param string               $inner  The table body markup.
	 */
	private static function whole_table( array $object, Hall_Map $map, string $inner ): string {
		$id    = self::text( $object, 'id' );
		$types = array();

		foreach ( Table_Seats::of( $object ) as $seat ) {
			if ( $seat['enabled'] ) {
				$type = $map->seats[ $id . ':' . $seat['number'] ]['type'] ?? null;

				if ( null === $type ) {
					return $inner;
				}

				$types[ (int) $type->id?->value() ] = $type;
			}
		}

		$type = 1 === count( $types ) ? reset( $types ) : null;

		if ( Sales_State::Open !== $map->sales || null === $type || null === $type->data->table_price ) {
			return $inner;
		}

		return sprintf(
			'<g class="sde-hall-map__table-button" data-table="%1$s" role="button" tabindex="0" aria-label="%2$s">%3$s</g>',
			esc_attr( $id ),
			/* translators: 1: table number, 2: price */
			esc_attr( sprintf( __( 'Whole table %1$s, %2$s', 'skaut-dance-events' ), self::text( $object, 'number' ), Money_Formatter::format( $type->data->table_price ) ) ),
			$inner
		);
	}

	/**
	 * One seat: filled when available, crossed out otherwise (solid when reserved, dashed when not for sale); the title names the seat, type, price and state.
	 *
	 * @param Hall_Map              $map    The map.
	 * @param array<string, string> $labels The state labels.
	 * @param string                $key    The seat key.
	 * @param int                   $x      The centre x.
	 * @param int                   $y      The centre y.
	 * @param int                   $radius The radius.
	 * @param string                $name   The seat name for people.
	 */
	private static function seat( Hall_Map $map, array $labels, string $key, int $x, int $y, int $radius, string $name ): string {
		$info  = $map->seats[ $key ] ?? null;
		$state = match ( true ) {
			null === $info => 'unavailable',
			$info['reserved'] => 'reserved',
			$info['available'] => 'available',
			default => 'unavailable',
		};
		$title = null === $info
			? $name . ' – ' . $labels['unavailable']
			: $name . ' – ' . $info['type']->data->name . ', ' . Money_Formatter::format( $info['type']->data->price ) . ' – ' . $labels[ $state ];
		$arm   = intdiv( $radius * 3, 5 );
		// The cross is always there so the view script can change the state; CSS shows it for taken seats.
		$cross = sprintf(
			'<path class="sde-hall-map__cross" d="M%1$d %2$d L%3$d %4$d M%1$d %4$d L%3$d %2$d" stroke="#50575e" stroke-width="2"%5$s/>',
			$x - $arm,
			$y - $arm,
			$x + $arm,
			$y + $arm,
			'available' === $state ? ' visibility="hidden"' : ''
		);
		// While sales are open, a seat of a public type is a button; its name leaves out the state, which changes.
		$button = null !== $info && Sales_State::Open === $map->sales
			? sprintf( ' role="button" tabindex="0" aria-pressed="false" aria-disabled="%s" aria-label="%s"', 'available' === $state ? 'false' : 'true', esc_attr( $name . ' – ' . $info['type']->data->name . ', ' . Money_Formatter::format( $info['type']->data->price ) ) )
			: '';

		return sprintf(
			'<g class="sde-hall-map__seat sde-hall-map__seat--%1$s" data-state="%1$s" data-seat="%2$s"%8$s><circle cx="%3$d" cy="%4$d" r="%5$d" fill="#ffffff" stroke="#50575e" stroke-width="2"/>%6$s<title>%7$s</title></g>',
			esc_attr( $state ),
			esc_attr( $key ),
			$x,
			$y,
			$radius,
			$cross,
			esc_html( $title ),
			$button
		);
	}

	/**
	 * The outline of a non-seat object: an ellipse for round tables, otherwise a rectangle.
	 *
	 * @param array<string, mixed> $object The canonical object.
	 * @param string               $type   Its type.
	 * @param int                  $x      Its x.
	 * @param int                  $y      Its y.
	 * @param int                  $width  Its width.
	 * @param int                  $height Its height.
	 */
	private static function shape( array $object, string $type, int $x, int $y, int $width, int $height ): string {
		if ( 'label' === $type ) {
			return '';
		}

		if ( 'table' === $type && 'round' === self::text( $object, 'shape' ) ) {
			return sprintf( '<ellipse class="sde-hall-map__shape" cx="%d" cy="%d" rx="%d" ry="%d" fill="#f6f7f7" stroke="#50575e" stroke-width="2"/>', $x + intdiv( $width, 2 ), $y + intdiv( $height, 2 ), intdiv( $width, 2 ), intdiv( $height, 2 ) );
		}

		return sprintf(
			'<rect class="sde-hall-map__shape" x="%d" y="%d" width="%d" height="%d" fill="#f6f7f7" stroke="#50575e" stroke-width="2"%s/>',
			$x,
			$y,
			$width,
			$height,
			'blocked_area' === $type ? ' stroke-dasharray="12 8"' : ''
		);
	}

	/**
	 * A centred caption sized to the object.
	 *
	 * @param string $text   The text.
	 * @param int    $x      The centre x.
	 * @param int    $y      The centre y.
	 * @param int    $height The object height.
	 */
	private static function caption( string $text, int $x, int $y, int $height ): string {
		if ( '' === $text ) {
			return '';
		}

		return sprintf(
			'<text class="sde-hall-map__caption" x="%d" y="%d" font-size="%d" text-anchor="middle" dominant-baseline="central" fill="#1d2327" aria-hidden="true">%s</text>',
			$x,
			$y,
			min( 40, max( 12, intdiv( $height, 3 ) ) ),
			esc_html( $text )
		);
	}

	/**
	 * A string field of a canonical object.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string               $key    The field.
	 */
	private static function text( array $object, string $key ): string {
		return is_string( $object[ $key ] ?? null ) ? $object[ $key ] : '';
	}

	/**
	 * An integer field of a canonical object.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string               $key    The field.
	 */
	private static function int( array $object, string $key ): int {
		return is_int( $object[ $key ] ?? null ) ? $object[ $key ] : 0;
	}
}

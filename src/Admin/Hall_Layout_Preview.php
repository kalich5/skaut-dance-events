<?php
/**
 * Contains the Hall_Layout_Preview class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Table_Seats;

/**
 * A static, read-only SVG drawing of a hall layout. All values are escaped.
 */
final class Hall_Layout_Preview {

	/**
	 * Fill colours by object type; states are also told apart by shape and text.
	 */
	private const FILLS = array(
		'table'        => '#f0f0f1',
		'seat'         => '#ffffff',
		'stage'        => '#c5d9ed',
		'dance_floor'  => '#f5e6ab',
		'bar'          => '#e5d4ef',
		'area'         => '#f6f7f7',
		'blocked_area' => '#dcdcde',
		'label'        => 'none',
		'decoration'   => '#e7f5e9',
	);

	/**
	 * The SVG markup.
	 *
	 * @param Hall_Layout $layout The layout.
	 * @param string      $title  The accessible title, e.g. the template name.
	 */
	public static function render( Hall_Layout $layout, string $title ): string {
		$id   = wp_unique_id( 'sde-hall-' );
		$desc = sprintf(
			/* translators: 1: number of tables, 2: number of seats */
			__( 'Hall layout with %1$d tables and %2$d seats.', 'skaut-dance-events' ),
			$layout->table_count(),
			$layout->seat_count()
		);
		$svg = sprintf(
			'<svg class="sde-hall-preview" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" role="img" aria-labelledby="%3$s-title %3$s-desc" style="display:block;max-width:100%%;height:auto;background:#fff;border:1px solid #c3c4c7"><title id="%3$s-title">%4$s</title><desc id="%3$s-desc">%5$s</desc>',
			$layout->width(),
			$layout->height(),
			esc_attr( $id ),
			esc_html( $title ),
			esc_html( $desc )
		);

		foreach ( $layout->objects() as $object ) {
			$svg .= self::object( $object );
		}

		return $svg . '</svg>';
	}

	/**
	 * One object, rotated around its centre.
	 *
	 * @param array<string, mixed> $object The canonical object.
	 */
	private static function object( array $object ): string {
		$type   = self::text( $object, 'type' );
		$x      = self::int( $object, 'x' );
		$y      = self::int( $object, 'y' );
		$width  = self::int( $object, 'width' );
		$height = self::int( $object, 'height' );
		$shape  = self::shape( $object, $type, $x, $y, $width, $height );
		$text   = match ( $type ) {
			'table' => self::text( $object, 'number' ),
			'label' => self::text( $object, 'text' ),
			'seat'  => trim( self::text( $object, 'row' ) . ' ' . self::text( $object, 'label' ) ),
			default => self::text( $object, 'label' ),
		};
		$svg = $shape . self::caption( $text, $x + intdiv( $width, 2 ), $y + intdiv( $height, 2 ), min( 40, max( 12, intdiv( $height, 3 ) ) ) );

		if ( 'table' === $type ) {
			foreach ( Table_Seats::of( $object ) as $seat ) {
				$svg .= sprintf(
					'<circle cx="%d" cy="%d" r="%d" fill="%s" stroke="#50575e" stroke-width="2"%s><title>%s</title></circle>',
					$seat['x'],
					$seat['y'],
					intdiv( Table_Seats::SEAT_SIZE, 2 ),
					$seat['enabled'] ? '#ffffff' : 'none',
					$seat['enabled'] ? '' : ' stroke-dasharray="4 4"',
					esc_html( $seat['label'] )
				);
			}
		}

		return sprintf(
			'<g class="sde-hall-object sde-hall-object--%s" transform="rotate(%d %d %d)">%s</g>',
			esc_attr( $type ),
			self::int( $object, 'rotation' ),
			$x + intdiv( $width, 2 ),
			$y + intdiv( $height, 2 ),
			$svg
		);
	}

	/**
	 * The outline of an object: an ellipse for seats and round tables, otherwise a rectangle.
	 *
	 * @param array<string, mixed> $object The canonical object.
	 * @param string               $type   Its type.
	 * @param int                  $x      Its x.
	 * @param int                  $y      Its y.
	 * @param int                  $width  Its width.
	 * @param int                  $height Its height.
	 */
	private static function shape( array $object, string $type, int $x, int $y, int $width, int $height ): string {
		$fill = self::FILLS[ $type ] ?? '#ffffff';

		if ( 'seat' === $type || ( 'table' === $type && 'round' === self::text( $object, 'shape' ) ) ) {
			return sprintf( '<ellipse cx="%d" cy="%d" rx="%d" ry="%d" fill="%s" stroke="#50575e" stroke-width="2"/>', $x + intdiv( $width, 2 ), $y + intdiv( $height, 2 ), intdiv( $width, 2 ), intdiv( $height, 2 ), esc_attr( $fill ) );
		}

		return sprintf(
			'<rect x="%d" y="%d" width="%d" height="%d" fill="%s" stroke="%s" stroke-width="2"%s/>',
			$x,
			$y,
			$width,
			$height,
			esc_attr( $fill ),
			'label' === $type ? 'none' : '#50575e',
			'blocked_area' === $type ? ' stroke-dasharray="12 8"' : ''
		);
	}

	/**
	 * A centred caption.
	 *
	 * @param string $text The text.
	 * @param int    $x    The centre x.
	 * @param int    $y    The centre y.
	 * @param int    $size The font size.
	 */
	private static function caption( string $text, int $x, int $y, int $size ): string {
		if ( '' === $text ) {
			return '';
		}

		return sprintf( '<text x="%d" y="%d" font-size="%d" text-anchor="middle" dominant-baseline="central" fill="#1d2327">%s</text>', $x, $y, $size, esc_html( $text ) );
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

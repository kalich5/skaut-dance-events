<?php
/**
 * Contains the Table_Seats class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

/**
 * The seats around a table: their labels and automatic positions (ADR-0016).
 *
 * Positions are canvas coordinates of seat centres before the table rotation; the rotation is applied around the
 * table centre by whoever draws it. The event snapshot (phase 08) uses the same placement.
 */
final class Table_Seats {

	/**
	 * The seat diameter in layout units.
	 */
	public const SEAT_SIZE = 40;

	/**
	 * The gap between the table edge and the seats.
	 */
	private const GAP = 5;

	/**
	 * The number of enabled seats of a canonical table object.
	 *
	 * @param array<string, mixed> $table The table.
	 */
	public static function count( array $table ): int {
		$disabled = $table['disabled_seats'] ?? array();

		return self::int( $table['seats'] ?? 0 ) - ( is_array( $disabled ) ? count( $disabled ) : 0 );
	}

	/**
	 * All seats of a canonical table object, enabled or not.
	 *
	 * @param array<string, mixed> $table The table.
	 *
	 * @return list<array{number: int, label: string, enabled: bool, x: int, y: int}>
	 */
	public static function of( array $table ): array {
		$seats    = self::int( $table['seats'] ?? 0 );
		$labels   = is_array( $table['seat_labels'] ?? null ) ? $table['seat_labels'] : array();
		$disabled = is_array( $table['disabled_seats'] ?? null ) ? $table['disabled_seats'] : array();
		$x        = self::int( $table['x'] ?? 0 );
		$y        = self::int( $table['y'] ?? 0 );
		$width    = self::int( $table['width'] ?? 0 );
		$height   = self::int( $table['height'] ?? 0 );
		$result   = array();

		for ( $number = 1; $number <= $seats; $number++ ) {
			$position = 'round' === ( $table['shape'] ?? '' )
				? self::around_circle( $number, $seats, $x, $y, $width, $height )
				: self::around_rectangle( $number, $seats, $x, $y, $width, $height );
			$label    = $labels[ $number ] ?? null;

			$result[] = array(
				'number'  => $number,
				'label'   => is_string( $label ) ? $label : (string) $number,
				'enabled' => ! in_array( $number, $disabled, true ),
				'x'       => $position[0],
				'y'       => $position[1],
			);
		}

		return $result;
	}

	/**
	 * A seat on a circle around a round table, the first at the top, clockwise.
	 *
	 * @param int $number The seat number.
	 * @param int $seats  The number of seats.
	 * @param int $x      The table left edge.
	 * @param int $y      The table top edge.
	 * @param int $width  The table width.
	 * @param int $height The table height.
	 *
	 * @return array{int, int}
	 */
	private static function around_circle( int $number, int $seats, int $x, int $y, int $width, int $height ): array {
		$radius = min( $width, $height ) / 2 + self::GAP + self::SEAT_SIZE / 2;
		$angle  = -M_PI / 2 + 2 * M_PI * ( $number - 1 ) / $seats;

		return array(
			(int) round( $x + $width / 2 + $radius * cos( $angle ) ),
			(int) round( $y + $height / 2 + $radius * sin( $angle ) ),
		);
	}

	/**
	 * A seat along the edges of a rectangular table, evenly spaced, clockwise from the top left.
	 *
	 * @param int $number The seat number.
	 * @param int $seats  The number of seats.
	 * @param int $x      The table left edge.
	 * @param int $y      The table top edge.
	 * @param int $width  The table width.
	 * @param int $height The table height.
	 *
	 * @return array{int, int}
	 */
	private static function around_rectangle( int $number, int $seats, int $x, int $y, int $width, int $height ): array {
		$offset   = self::GAP + self::SEAT_SIZE / 2;
		$distance = ( $number - 0.5 ) * 2 * ( $width + $height ) / $seats;

		if ( $distance < $width ) {
			$point = array( $x + $distance, $y - $offset );
		} elseif ( $distance < $width + $height ) {
			$point = array( $x + $width + $offset, $y + $distance - $width );
		} elseif ( $distance < 2 * $width + $height ) {
			$point = array( $x + 2 * $width + $height - $distance, $y + $height + $offset );
		} else {
			$point = array( $x - $offset, $y + 2 * ( $width + $height ) - $distance );
		}

		return array( (int) round( $point[0] ), (int) round( $point[1] ) );
	}

	/**
	 * A canonical integer field.
	 *
	 * @param mixed $value The value.
	 */
	private static function int( mixed $value ): int {
		return is_int( $value ) ? $value : 0;
	}
}

<?php
/**
 * Contains the Hall_Layout class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

use JsonException;

/**
 * A validated hall layout document, schema 1 (requirement 04, ADR-0016).
 *
 * Every layout that reaches storage passes through `from_array()`; the stored form is `to_array()`.
 */
final class Hall_Layout {

	public const SCHEMA          = 1;
	public const MIN_SIZE        = 100;
	public const MAX_SIZE        = 10000;
	public const MAX_GRID        = 500;
	public const DEFAULT_GRID    = 50;
	public const MAX_OBJECTS     = 1000;
	public const MAX_TABLE_SEATS = 30;
	public const LABEL_MAX       = 50;
	public const SHORT_MAX       = 20;
	public const TEXT_MAX        = 200;

	public const TYPES  = array( 'table', 'seat', 'stage', 'dance_floor', 'bar', 'area', 'blocked_area', 'label', 'decoration' );
	public const SHAPES = array( 'round', 'rect' );

	private const ROOT_KEYS   = array( 'schema', 'width', 'height', 'grid', 'objects' );
	private const COMMON_KEYS = array( 'id', 'type', 'x', 'y', 'width', 'height', 'rotation', 'label' );
	private const EXTRA_KEYS  = array(
		'table' => array( 'shape', 'number', 'seats', 'seat_labels', 'disabled_seats' ),
		'seat'  => array( 'row' ),
		'label' => array( 'text' ),
	);

	/**
	 * Constructs the layout from validated, canonical parts.
	 *
	 * @param int                        $width   The canvas width.
	 * @param int                        $height  The canvas height.
	 * @param int                        $grid    The grid step.
	 * @param list<array<string, mixed>> $objects The canonical objects.
	 */
	private function __construct(
		private readonly int $width,
		private readonly int $height,
		private readonly int $grid,
		private readonly array $objects
	) {}

	/**
	 * An empty layout.
	 *
	 * @param int $width  The canvas width.
	 * @param int $height The canvas height.
	 *
	 * @throws Invalid_Hall_Layout If the size is out of range.
	 */
	public static function empty( int $width, int $height ): self {
		return self::from_array(
			array(
				'schema'  => self::SCHEMA,
				'width'   => $width,
				'height'  => $height,
				'grid'    => self::DEFAULT_GRID,
				'objects' => array(),
			)
		);
	}

	/**
	 * Parses and validates a JSON document.
	 *
	 * @param string $json The JSON.
	 *
	 * @throws Invalid_Hall_Layout If the JSON or the document is invalid.
	 */
	public static function from_json( string $json ): self {
		return self::from_array( self::decode( $json ) );
	}

	/**
	 * Decodes JSON with a depth limit.
	 *
	 * @param string $json The JSON.
	 *
	 * @throws Invalid_Hall_Layout If the JSON is malformed or too deep.
	 */
	public static function decode( string $json ): mixed {
		try {
			return json_decode( $json, true, 16, JSON_THROW_ON_ERROR );
		} catch ( JsonException ) {
			self::fail( '', 'invalid_json' );
		}
	}

	/**
	 * Validates a decoded document.
	 *
	 * @param mixed $data The decoded document.
	 *
	 * @throws Invalid_Hall_Layout If the document is invalid.
	 */
	public static function from_array( mixed $data ): self {
		$root = self::map( $data, '' );
		self::only_keys( $root, self::ROOT_KEYS, '' );

		if ( self::SCHEMA !== self::int( $root, 'schema', '', 0, PHP_INT_MAX ) ) {
			self::fail( 'schema', 'unsupported_schema' );
		}

		$width   = self::int( $root, 'width', '', self::MIN_SIZE, self::MAX_SIZE );
		$height  = self::int( $root, 'height', '', self::MIN_SIZE, self::MAX_SIZE );
		$grid    = self::int( $root, 'grid', '', 1, self::MAX_GRID );
		$objects = $root['objects'] ?? null;

		if ( ! is_array( $objects ) || ! array_is_list( $objects ) ) {
			self::fail( 'objects', null === $objects ? 'required' : 'type' );
		}

		if ( count( $objects ) > self::MAX_OBJECTS ) {
			self::fail( 'objects', 'too_many' );
		}

		$seen      = array(
			'id'     => array(),
			'number' => array(),
			'seat'   => array(),
		);
		$canonical = array();

		foreach ( $objects as $index => $object ) {
			$canonical[] = self::object( $object, 'objects.' . $index, $width, $height, $seen );
		}

		return new self( $width, $height, $grid, $canonical );
	}

	/**
	 * The layout with another canvas size; all objects must still fit.
	 *
	 * @param int $width  The canvas width.
	 * @param int $height The canvas height.
	 *
	 * @throws Invalid_Hall_Layout If the size is out of range or an object no longer fits.
	 */
	public function with_size( int $width, int $height ): self {
		return self::from_array(
			array_merge(
				$this->to_array(),
				array(
					'width'  => $width,
					'height' => $height,
				)
			)
		);
	}

	/**
	 * The canonical document.
	 *
	 * @return array{schema: int, width: int, height: int, grid: int, objects: list<array<string, mixed>>}
	 */
	public function to_array(): array {
		return array(
			'schema'  => self::SCHEMA,
			'width'   => $this->width,
			'height'  => $this->height,
			'grid'    => $this->grid,
			'objects' => $this->objects,
		);
	}

	/**
	 * The canonical document as JSON.
	 */
	public function to_json(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain code without WordPress; the data is validated and always encodable.
		return (string) json_encode( $this->to_array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * The canvas width.
	 */
	public function width(): int {
		return $this->width;
	}

	/**
	 * The canvas height.
	 */
	public function height(): int {
		return $this->height;
	}

	/**
	 * The canonical objects.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function objects(): array {
		return $this->objects;
	}

	/**
	 * The number of sellable seats: enabled table seats and standalone seats.
	 */
	public function seat_count(): int {
		$count = 0;

		foreach ( $this->objects as $object ) {
			if ( 'table' === $object['type'] ) {
				$count += Table_Seats::count( $object );
			} elseif ( 'seat' === $object['type'] ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * The number of tables.
	 */
	public function table_count(): int {
		return count( array_filter( $this->objects, static fn ( array $object ): bool => 'table' === $object['type'] ) );
	}

	/**
	 * Validates one object.
	 *
	 * @param mixed                              $data   The object.
	 * @param string                             $path   Its path.
	 * @param int                                $width  The canvas width.
	 * @param int                                $height The canvas height.
	 * @param array<string, array<string, true>> $seen   IDs, table numbers and seat labels seen so far.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Invalid_Hall_Layout If the object is invalid.
	 */
	private static function object( mixed $data, string $path, int $width, int $height, array &$seen ): array {
		$object = self::map( $data, $path );
		$type   = $object['type'] ?? null;

		if ( ! is_string( $type ) ) {
			self::fail( self::path( $path, 'type' ), null === $type ? 'required' : 'type' );
		}

		if ( ! in_array( $type, self::TYPES, true ) ) {
			self::fail( self::path( $path, 'type' ), 'unknown_type' );
		}

		self::only_keys( $object, array_merge( self::COMMON_KEYS, self::EXTRA_KEYS[ $type ] ?? array() ), $path );

		$id = self::string( $object, 'id', $path, 32, true );

		if ( 1 !== preg_match( '/^[a-z0-9-]+$/D', $id ) ) {
			self::fail( self::path( $path, 'id' ), 'invalid_format' );
		}

		self::unique( $seen, 'id', $id, self::path( $path, 'id' ) );

		$result = array(
			'id'       => $id,
			'type'     => $type,
			'x'        => self::int( $object, 'x', $path, 0, $width - 1 ),
			'y'        => self::int( $object, 'y', $path, 0, $height - 1 ),
			'width'    => self::int( $object, 'width', $path, 1, $width ),
			'height'   => self::int( $object, 'height', $path, 1, $height ),
			'rotation' => array_key_exists( 'rotation', $object ) ? self::int( $object, 'rotation', $path, 0, 359 ) : 0,
		);

		if ( $result['x'] + $result['width'] > $width ) {
			self::fail( self::path( $path, 'width' ), 'out_of_range' );
		}

		if ( $result['y'] + $result['height'] > $height ) {
			self::fail( self::path( $path, 'height' ), 'out_of_range' );
		}

		$label = self::string( $object, 'label', $path, self::LABEL_MAX, 'seat' === $type );

		if ( '' !== $label ) {
			$result['label'] = $label;
		}

		return match ( $type ) {
			'table' => self::table( $object, $path, $result, $seen ),
			'seat'  => self::seat( $object, $path, $result, $seen ),
			'label' => array_merge( $result, array( 'text' => self::string( $object, 'text', $path, self::TEXT_MAX, true ) ) ),
			default => $result,
		};
	}

	/**
	 * Validates the table fields.
	 *
	 * @param array<array-key, mixed>            $object The object.
	 * @param string                             $path   Its path.
	 * @param array<string, mixed>               $result The validated common fields.
	 * @param array<string, array<string, true>> $seen   Values seen so far.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Invalid_Hall_Layout If a field is invalid.
	 */
	private static function table( array $object, string $path, array $result, array &$seen ): array {
		$shape = $object['shape'] ?? null;

		if ( ! is_string( $shape ) || ! in_array( $shape, self::SHAPES, true ) ) {
			self::fail( self::path( $path, 'shape' ), null === $shape ? 'required' : 'invalid_value' );
		}

		$number = self::string( $object, 'number', $path, self::SHORT_MAX, true );
		self::unique( $seen, 'number', $number, self::path( $path, 'number' ) );
		$seats = self::int( $object, 'seats', $path, 1, self::MAX_TABLE_SEATS );

		$result['shape']  = $shape;
		$result['number'] = $number;
		$result['seats']  = $seats;

		$labels = self::seat_labels( $object['seat_labels'] ?? array(), self::path( $path, 'seat_labels' ), $seats );

		if ( array() !== $labels ) {
			$result['seat_labels'] = $labels;
		}

		$disabled = self::disabled_seats( $object['disabled_seats'] ?? array(), self::path( $path, 'disabled_seats' ), $seats );

		if ( array() !== $disabled ) {
			$result['disabled_seats'] = $disabled;
		}

		return $result;
	}

	/**
	 * Validates the standalone seat fields.
	 *
	 * @param array<array-key, mixed>            $object The object.
	 * @param string                             $path   Its path.
	 * @param array<string, mixed>               $result The validated common fields, including the label.
	 * @param array<string, array<string, true>> $seen   Values seen so far.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Invalid_Hall_Layout If a field is invalid.
	 */
	private static function seat( array $object, string $path, array $result, array &$seen ): array {
		$row = self::string( $object, 'row', $path, self::SHORT_MAX, false );
		self::unique( $seen, 'seat', $row . "\0" . (string) $result['label'], self::path( $path, 'label' ) );

		if ( '' !== $row ) {
			$result['row'] = $row;
		}

		return $result;
	}

	/**
	 * Validates custom labels of table seats: seat number (1-based) => label, unique within the table.
	 *
	 * @param mixed  $data  The labels.
	 * @param string $path  Their path.
	 * @param int    $seats The number of seats.
	 *
	 * @return array<int, string>
	 *
	 * @throws Invalid_Hall_Layout If a label or seat number is invalid.
	 */
	private static function seat_labels( mixed $data, string $path, int $seats ): array {
		if ( ! is_array( $data ) ) {
			self::fail( $path, 'type' );
		}

		$labels = array();

		foreach ( $data as $seat => $label ) {
			if ( ! is_int( $seat ) || $seat < 1 || $seat > $seats ) {
				self::fail( self::path( $path, (string) $seat ), 'out_of_range' );
			}

			$label = self::seat_label( $label, self::path( $path, (string) $seat ) );

			if ( in_array( $label, $labels, true ) ) {
				self::fail( self::path( $path, (string) $seat ), 'duplicate' );
			}

			$labels[ $seat ] = $label;
		}

		ksort( $labels );

		return $labels;
	}

	/**
	 * Validates one custom seat label.
	 *
	 * @param mixed  $label The label.
	 * @param string $path  Its path.
	 *
	 * @throws Invalid_Hall_Layout If the label is not a short non-empty string.
	 */
	private static function seat_label( mixed $label, string $path ): string {
		if ( ! is_string( $label ) ) {
			self::fail( $path, 'type' );
		}

		$label = trim( $label );

		if ( '' === $label || mb_strlen( $label ) > self::SHORT_MAX ) {
			self::fail( $path, 'invalid_value' );
		}

		return $label;
	}

	/**
	 * Validates disabled table seats: a list of seat numbers; at least one seat stays enabled.
	 *
	 * @param mixed  $data  The seat numbers.
	 * @param string $path  Their path.
	 * @param int    $seats The number of seats.
	 *
	 * @return list<int>
	 *
	 * @throws Invalid_Hall_Layout If a seat number is invalid or all seats are disabled.
	 */
	private static function disabled_seats( mixed $data, string $path, int $seats ): array {
		if ( ! is_array( $data ) || ! array_is_list( $data ) ) {
			self::fail( $path, 'type' );
		}

		$disabled = array();

		foreach ( $data as $index => $seat ) {
			if ( ! is_int( $seat ) || $seat < 1 || $seat > $seats ) {
				self::fail( self::path( $path, (string) $index ), 'out_of_range' );
			}

			if ( in_array( $seat, $disabled, true ) ) {
				self::fail( self::path( $path, (string) $index ), 'duplicate' );
			}

			$disabled[] = $seat;
		}

		if ( count( $disabled ) === $seats ) {
			self::fail( $path, 'all_disabled' );
		}

		sort( $disabled );

		return $disabled;
	}

	/**
	 * A JSON object as an array.
	 *
	 * @param mixed  $data The value.
	 * @param string $path Its path.
	 *
	 * @return array<array-key, mixed>
	 *
	 * @throws Invalid_Hall_Layout If the value is not an object.
	 */
	private static function map( mixed $data, string $path ): array {
		if ( ! is_array( $data ) || ( array() !== $data && array_is_list( $data ) ) ) {
			self::fail( $path, 'type' );
		}

		return $data;
	}

	/**
	 * Rejects keys outside a list.
	 *
	 * @param array<array-key, mixed> $data    The object.
	 * @param list<string>            $allowed The allowed keys.
	 * @param string                  $path    Its path.
	 *
	 * @throws Invalid_Hall_Layout On an unknown key.
	 */
	private static function only_keys( array $data, array $allowed, string $path ): void {
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				self::fail( self::path( $path, (string) $key ), 'unknown_key' );
			}
		}
	}

	/**
	 * A required integer in a range.
	 *
	 * @param array<array-key, mixed> $data The object.
	 * @param string                  $key  The key.
	 * @param string                  $path The object path.
	 * @param int                     $min  The minimum.
	 * @param int                     $max  The maximum.
	 *
	 * @throws Invalid_Hall_Layout If the value is missing, not an integer or out of range.
	 */
	private static function int( array $data, string $key, string $path, int $min, int $max ): int {
		if ( ! array_key_exists( $key, $data ) ) {
			self::fail( self::path( $path, $key ), 'required' );
		}

		$value = $data[ $key ];

		if ( ! is_int( $value ) ) {
			self::fail( self::path( $path, $key ), 'type' );
		}

		if ( $value < $min || $value > $max ) {
			self::fail( self::path( $path, $key ), 'out_of_range' );
		}

		return $value;
	}

	/**
	 * A trimmed string; empty when optional and missing.
	 *
	 * @param array<array-key, mixed> $data       The object.
	 * @param string                  $key        The key.
	 * @param string                  $path       The object path.
	 * @param int                     $max_length The maximum number of characters.
	 * @param bool                    $required   Whether the value may not be empty.
	 *
	 * @throws Invalid_Hall_Layout If the value is not a string, empty but required, or too long.
	 */
	private static function string( array $data, string $key, string $path, int $max_length, bool $required ): string {
		$value = $data[ $key ] ?? '';

		if ( ! is_string( $value ) ) {
			self::fail( self::path( $path, $key ), 'type' );
		}

		$value = trim( $value );

		if ( $required && '' === $value ) {
			self::fail( self::path( $path, $key ), 'required' );
		}

		if ( mb_strlen( $value ) > $max_length ) {
			self::fail( self::path( $path, $key ), 'too_long' );
		}

		return $value;
	}

	/**
	 * Records a value that must be unique.
	 *
	 * @param array<string, array<string, true>> $seen  Values seen so far.
	 * @param string                             $kind  The kind of value.
	 * @param string                             $value The value.
	 * @param string                             $path  Its path.
	 *
	 * @throws Invalid_Hall_Layout If the value was seen before.
	 */
	private static function unique( array &$seen, string $kind, string $value, string $path ): void {
		if ( isset( $seen[ $kind ][ $value ] ) ) {
			self::fail( $path, 'duplicate' );
		}

		$seen[ $kind ][ $value ] = true;
	}

	/**
	 * Stops with a validation error.
	 *
	 * @param string $path       Where in the document.
	 * @param string $error_code The error code.
	 *
	 * @throws Invalid_Hall_Layout Always.
	 */
	private static function fail( string $path, string $error_code ): never {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Document path and code, not output.
		throw new Invalid_Hall_Layout( $path, $error_code );
	}

	/**
	 * Joins a path.
	 *
	 * @param string $path The parent path.
	 * @param string $key  The key.
	 */
	private static function path( string $path, string $key ): string {
		return '' === $path ? $key : $path . '.' . $key;
	}
}

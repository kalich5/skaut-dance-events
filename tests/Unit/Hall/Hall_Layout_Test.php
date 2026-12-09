<?php
/**
 * Contains the Hall_Layout_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Hall;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Layout;
use SkautDance\Events\Domain\Hall\Table_Seats;

/**
 * Tests the layout document validation and the seat placement.
 *
 * @covers \SkautDance\Events\Domain\Hall\Hall_Layout
 * @covers \SkautDance\Events\Domain\Hall\Table_Seats
 */
final class Hall_Layout_Test extends TestCase {

	/**
	 * Tests that a valid document survives a JSON round trip in canonical form and counts its seats.
	 */
	public function test_round_trip_and_counts(): void {
		$layout = Hall_Layout::from_array( self::document() );

		$this->assertSame( 2, $layout->table_count() );
		$this->assertSame( 8 + 5 + 1, $layout->seat_count(), 'Disabled table seats are not sellable; standalone seats are.' );
		$this->assertEquals( $layout, Hall_Layout::from_json( $layout->to_json() ) );
		$this->assertSame( 0, $layout->objects()[0]['rotation'], 'Rotation defaults to 0.' );
		$this->assertSame( array( 1 => 'A' ), $layout->objects()[0]['seat_labels'] );
	}

	/**
	 * Tests that the seat positions shared with the JS editor (tests/Fixtures/table-seats.json) are still current.
	 */
	public function test_seat_fixture_shared_with_editor(): void {
		$cases = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/Fixtures/table-seats.json' ), true, 16, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture.

		$this->assertIsArray( $cases );
		$this->assertNotEmpty( $cases );

		foreach ( $cases as $case ) {
			$this->assertSame( $case['seats'], Table_Seats::of( $case['table'] ) );
		}
	}

	/**
	 * Tests the canvas size change, which must keep all objects inside.
	 */
	public function test_with_size(): void {
		$layout = Hall_Layout::from_array( self::document() );

		$this->assertSame( 3000, $layout->with_size( 3000, 2000 )->width() );

		$this->expectExceptionObject( new Invalid_Hall_Layout( 'objects.1.width', 'out_of_range' ) );
		$layout->with_size( 500, 2000 );
	}

	/**
	 * Tests that invalid documents are refused with a path and an error code.
	 *
	 * @dataProvider invalid_documents
	 *
	 * @param callable(array<string, mixed>): mixed $change The change to a valid document.
	 * @param string                                $path   The expected path.
	 * @param string                                $code   The expected error code.
	 */
	public function test_invalid_document( callable $change, string $path, string $code ): void {
		try {
			Hall_Layout::from_array( $change( self::document() ) );
			$this->fail( 'Expected Invalid_Hall_Layout.' );
		} catch ( Invalid_Hall_Layout $exception ) {
			$this->assertSame( array( $path, $code ), array( $exception->path, $exception->error_code ) );
		}
	}

	/**
	 * Invalid changes of the valid document.
	 *
	 * @return array<string, array{callable(array<string, mixed>): mixed, string, string}>
	 */
	public static function invalid_documents(): array {
		return array(
			'not an object'        => array( static fn (): string => 'x', '', 'type' ),
			'unknown root key'     => array( self::set( 'script', 1 ), 'script', 'unknown_key' ),
			'other schema'         => array( self::set( 'schema', 2 ), 'schema', 'unsupported_schema' ),
			'too small'            => array( self::set( 'width', 99 ), 'width', 'out_of_range' ),
			'string width'         => array( self::set( 'width', '2000' ), 'width', 'type' ),
			'objects not a list'   => array( self::set( 'objects', array( 'a' => array() ) ), 'objects', 'type' ),
			'too many objects'     => array( self::set( 'objects', array_fill( 0, Hall_Layout::MAX_OBJECTS + 1, array() ) ), 'objects', 'too_many' ),
			'unknown type'         => array( self::set( 'type', 'pool', 0 ), 'objects.0.type', 'unknown_type' ),
			'key of another type'  => array( self::set( 'text', 'Hi', 0 ), 'objects.0.text', 'unknown_key' ),
			'bad id'               => array( self::set( 'id', 'T 1', 0 ), 'objects.0.id', 'invalid_format' ),
			'duplicate id'         => array( self::set( 'id', 't1', 1 ), 'objects.1.id', 'duplicate' ),
			'outside the canvas'   => array( self::set( 'x', 1950, 0 ), 'objects.0.width', 'out_of_range' ),
			'negative position'    => array( self::set( 'y', -1, 0 ), 'objects.0.y', 'out_of_range' ),
			'rotation'             => array( self::set( 'rotation', 360, 0 ), 'objects.0.rotation', 'out_of_range' ),
			'shape'                => array( self::set( 'shape', 'oval', 0 ), 'objects.0.shape', 'invalid_value' ),
			'duplicate number'     => array( self::set( 'number', '1', 1 ), 'objects.1.number', 'duplicate' ),
			'too many seats'       => array( self::set( 'seats', Hall_Layout::MAX_TABLE_SEATS + 1, 0 ), 'objects.0.seats', 'out_of_range' ),
			'label of no seat'     => array( self::set( 'seat_labels', array( 9 => 'X' ), 0 ), 'objects.0.seat_labels.9', 'out_of_range' ),
			'duplicate seat label' => array(
				self::set(
					'seat_labels',
					array(
						1 => 'A',
						2 => 'A',
					),
					0
				),
				'objects.0.seat_labels.2',
				'duplicate',
			),
			'empty seat label'     => array( self::set( 'seat_labels', array( 1 => ' ' ), 0 ), 'objects.0.seat_labels.1', 'invalid_value' ),
			'disabled no seat'     => array( self::set( 'disabled_seats', array( 0 ), 1 ), 'objects.1.disabled_seats.0', 'out_of_range' ),
			'all disabled'         => array( self::set( 'disabled_seats', array( 1, 2, 3, 4, 5, 6 ), 1 ), 'objects.1.disabled_seats', 'all_disabled' ),
			'seat without label'   => array( self::set( 'label', '', 2 ), 'objects.2.label', 'required' ),
			'duplicate seat'       => array(
				static function ( array $document ): array {
					$document['objects'][] = array_merge( $document['objects'][2], array( 'id' => 's2' ) );

					return $document;
				},
				'objects.4.label',
				'duplicate',
			),
			'label without text'   => array( self::set( 'text', '', 3 ), 'objects.3.text', 'required' ),
		);
	}

	/**
	 * A change that sets a root or object field.
	 *
	 * @param string   $key   The field.
	 * @param mixed    $value The value.
	 * @param int|null $index The object index, or null for the root.
	 *
	 * @return callable(array<string, mixed>): array<string, mixed>
	 */
	private static function set( string $key, mixed $value, ?int $index = null ): callable {
		return static function ( array $document ) use ( $key, $value, $index ): array {
			if ( null === $index ) {
				$document[ $key ] = $value;
			} else {
				$document['objects'][ $index ][ $key ] = $value;
			}

			return $document;
		};
	}

	/**
	 * Tests that malformed and too deep JSON is refused.
	 */
	public function test_invalid_json(): void {
		foreach ( array( '{', str_repeat( '[', 20 ) . str_repeat( ']', 20 ) ) as $json ) {
			try {
				Hall_Layout::from_json( $json );
				$this->fail( 'Expected Invalid_Hall_Layout.' );
			} catch ( Invalid_Hall_Layout $exception ) {
				$this->assertSame( 'invalid_json', $exception->error_code );
			}
		}
	}

	/**
	 * Tests the automatic placement around a round table: first at the top, clockwise.
	 */
	public function test_round_table_seats(): void {
		$seats = Table_Seats::of(
			array(
				'shape'          => 'round',
				'x'              => 100,
				'y'              => 100,
				'width'          => 100,
				'height'         => 100,
				'seats'          => 4,
				'disabled_seats' => array( 3 ),
			)
		);

		$this->assertSame( array( 150, 75 ), array( $seats[0]['x'], $seats[0]['y'] ) );
		$this->assertSame( array( 225, 150 ), array( $seats[1]['x'], $seats[1]['y'] ) );
		$this->assertSame( array( true, true, false, true ), array_column( $seats, 'enabled' ) );
		$this->assertSame( array( '1', '2', '3', '4' ), array_column( $seats, 'label' ) );
	}

	/**
	 * Tests the automatic placement around a rectangular table, evenly along the perimeter.
	 */
	public function test_rectangular_table_seats(): void {
		$seats = Table_Seats::of(
			array(
				'shape'       => 'rect',
				'x'           => 100,
				'y'           => 100,
				'width'       => 100,
				'height'      => 50,
				'seats'       => 6,
				'seat_labels' => array( 6 => 'Host' ),
			)
		);

		$this->assertSame(
			array( array( 125, 75 ), array( 175, 75 ), array( 225, 125 ), array( 175, 175 ), array( 125, 175 ), array( 75, 125 ) ),
			array_map( static fn ( array $seat ): array => array( $seat['x'], $seat['y'] ), $seats )
		);
		$this->assertSame( 'Host', $seats[5]['label'] );
	}

	/**
	 * A valid document: a round and a rectangular table, a seat and a label.
	 *
	 * @return array<string, mixed>
	 */
	public static function document(): array {
		return array(
			'schema'  => 1,
			'width'   => 2000,
			'height'  => 1500,
			'grid'    => 50,
			'objects' => array(
				array(
					'id'          => 't1',
					'type'        => 'table',
					'shape'       => 'round',
					'number'      => '1',
					'seats'       => 8,
					'seat_labels' => array( 1 => 'A' ),
					'x'           => 100,
					'y'           => 100,
					'width'       => 150,
					'height'      => 150,
				),
				array(
					'id'             => 't2',
					'type'           => 'table',
					'shape'          => 'rect',
					'number'         => '2',
					'seats'          => 6,
					'disabled_seats' => array( 6 ),
					'x'              => 400,
					'y'              => 100,
					'width'          => 200,
					'height'         => 100,
					'rotation'       => 90,
				),
				array(
					'id'     => 's1',
					'type'   => 'seat',
					'row'    => 'A',
					'label'  => '1',
					'x'      => 800,
					'y'      => 100,
					'width'  => 40,
					'height' => 40,
				),
				array(
					'id'     => 'l1',
					'type'   => 'label',
					'text'   => 'Podium',
					'x'      => 100,
					'y'      => 1000,
					'width'  => 300,
					'height' => 50,
				),
			),
		);
	}
}

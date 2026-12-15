<?php
/**
 * Contains the Hall_Template_Service_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Hall;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Layout;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Template;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;

/**
 * Tests the hall template use cases.
 *
 * @covers \SkautDance\Events\Application\Hall\Hall_Template_Service
 * @covers \SkautDance\Events\Domain\Hall\Hall_Template
 */
final class Hall_Template_Service_Test extends TestCase {

	/**
	 * The repository.
	 *
	 * @var In_Memory_Hall_Template_Repository
	 */
	private In_Memory_Hall_Template_Repository $templates;

	/**
	 * The clock.
	 *
	 * @var Fixed_Clock
	 */
	private Fixed_Clock $clock;

	/**
	 * The service.
	 *
	 * @var Hall_Template_Service
	 */
	private Hall_Template_Service $service;

	/**
	 * Sets up the service.
	 */
	protected function setUp(): void {
		$this->templates = new In_Memory_Hall_Template_Repository();
		$this->clock     = new Fixed_Clock( new DateTimeImmutable( '2027-01-01 10:00:00 UTC' ) );
		$this->service   = new Hall_Template_Service( $this->templates, $this->clock );
	}

	/**
	 * Tests create, update and the version check.
	 */
	public function test_create_and_update(): void {
		$id = $this->service->create( '  Sokolovna  ', 'Velký sál', 2000, 1500 );

		$template = $this->service->get( $id );
		$this->assertSame( 'Sokolovna', $template->name );
		$this->assertSame( 1, $template->version );
		$this->assertSame( array(), $template->layout->objects() );

		$this->clock->now = new DateTimeImmutable( '2027-01-02 10:00:00 UTC' );
		$this->service->update( $id, 1, 'Sokolovna 2', '', 3000, 2000 );

		$template = $this->service->get( $id );
		$this->assertSame( array( 'Sokolovna 2', 2, 3000 ), array( $template->name, $template->version, $template->layout->width() ) );
		$this->assertEquals( $this->clock->now, $template->updated_at );
		$this->assertEquals( new DateTimeImmutable( '2027-01-01 10:00:00 UTC' ), $template->created_at );

		$this->expectException( Concurrent_Modification::class );
		$this->service->update( $id, 1, 'Stale', '', 3000, 2000 );
	}

	/**
	 * Tests the name and description rules.
	 */
	public function test_invalid_details(): void {
		foreach ( array(
			array( ' ', '', 'name', 'required' ),
			array( str_repeat( 'a', 201 ), '', 'name', 'too_long' ),
			array( 'Sál', str_repeat( 'a', 2001 ), 'description', 'too_long' ),
		) as list( $name, $description, $field, $code ) ) {
			try {
				$this->service->create( $name, $description, 2000, 1500 );
				$this->fail( 'Expected Invalid_Hall_Template.' );
			} catch ( Invalid_Hall_Template $exception ) {
				$this->assertSame( array( $field, $code ), array( $exception->field, $exception->error_code ) );
			}
		}

		$this->assertSame( 0, $this->templates->count() );
	}

	/**
	 * Tests that a canvas size out of range is refused.
	 */
	public function test_invalid_size(): void {
		$this->expectExceptionObject( new Invalid_Hall_Layout( 'width', 'out_of_range' ) );
		$this->service->create( 'Sál', '', 50, 1500 );
	}

	/**
	 * Tests that a layout replacement keeps the details and bumps the version.
	 */
	public function test_replace_layout(): void {
		$id = $this->service->create( 'Sál', 'Popis', 2000, 1500 );

		$this->service->replace_layout( $id, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		$template = $this->service->get( $id );
		$this->assertSame( array( 'Sál', 'Popis', 2, 14 ), array( $template->name, $template->description, $template->version, $template->layout->seat_count() ) );
	}

	/**
	 * Tests that a copy is independent of the original.
	 */
	public function test_duplicate(): void {
		$id = $this->service->create( 'Sál', 'Popis', 2000, 1500 );
		$this->service->replace_layout( $id, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		$copy_id = $this->service->duplicate( $id, 'Kopie' );
		$this->service->delete( $id, 2 );

		$copy = $this->service->get( $copy_id );
		$this->assertNotSame( $id->value(), $copy_id->value() );
		$this->assertSame( array( 'Kopie', 'Popis', 1, 14 ), array( $copy->name, $copy->description, $copy->version, $copy->layout->seat_count() ) );
	}

	/**
	 * Tests delete with the version check and unknown IDs.
	 */
	public function test_delete(): void {
		$id = $this->service->create( 'Sál', '', 2000, 1500 );

		try {
			$this->service->delete( $id, 2 );
			$this->fail( 'Expected Concurrent_Modification.' );
		} catch ( Concurrent_Modification ) {
			$this->assertSame( 1, $this->templates->count() );
		}

		$this->service->delete( $id, 1 );
		$this->assertSame( 0, $this->templates->count() );

		$this->expectException( Not_Found::class );
		$this->service->delete( $id, 1 );
	}

	/**
	 * Tests that an export can be imported again as an equal template.
	 */
	public function test_export_import_round_trip(): void {
		$id = $this->service->create( 'Sokolovna "Ples"', 'Řádek 1', 2000, 1500 );
		$this->service->replace_layout( $id, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		$json = $this->service->export( $id );
		$data = json_decode( $json, true );
		$this->assertIsArray( $data );
		$this->assertSame( array( Hall_Template_Service::EXPORT_FORMAT, 1 ), array( $data['format'], $data['version'] ) );

		$imported = $this->service->get( $this->service->import( $json, 'fallback' ) );
		$original = $this->service->get( $id );
		$this->assertSame( array( 'Sokolovna "Ples"', 'Řádek 1' ), array( $imported->name, $imported->description ) );
		$this->assertEquals( $original->layout, $imported->layout );
	}

	/**
	 * Tests that a bare layout document is imported under the fallback name.
	 */
	public function test_import_bare_layout(): void {
		$json = (string) json_encode( Hall_Layout_Test::document() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Unit test without WordPress.

		$template = $this->service->get( $this->service->import( $json, 'sokolovna' ) );

		$this->assertSame( array( 'sokolovna', 14 ), array( $template->name, $template->layout->seat_count() ) );
	}

	/**
	 * Tests that invalid files are refused and nothing is stored.
	 */
	public function test_import_refuses_invalid_files(): void {
		$cases = array(
			'not json'       => array( '{', 'invalid_json' ),
			'foreign file'   => array( '{"format":"other","version":1,"layout":{}}', 'unsupported_format' ),
			'newer export'   => array( '{"format":"' . Hall_Template_Service::EXPORT_FORMAT . '","version":2,"layout":{}}', 'unsupported_format' ),
			'invalid layout' => array( '{"format":"' . Hall_Template_Service::EXPORT_FORMAT . '","version":1,"layout":{"schema":1}}', 'required' ),
		);

		foreach ( $cases as $name => list( $json, $code ) ) {
			try {
				$this->service->import( $json, 'x' );
				$this->fail( 'Expected Invalid_Hall_Layout: ' . $name );
			} catch ( Invalid_Hall_Layout $exception ) {
				$this->assertSame( $code, $exception->error_code, $name );
			}
		}

		$this->assertSame( 0, $this->templates->count() );
	}

	/**
	 * Tests that an unknown template is reported.
	 */
	public function test_unknown_template(): void {
		$this->expectException( Not_Found::class );
		$this->service->export( new Hall_Template_Id( 99 ) );
	}
}

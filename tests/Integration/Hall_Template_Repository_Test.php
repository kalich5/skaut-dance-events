<?php
/**
 * Contains the Hall_Template_Repository_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use WP_UnitTestCase;

/**
 * Tests the hall templates table and its repository. The plugin migrates the main site when it loads.
 *
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0002_Hall_Templates
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository
 */
final class Hall_Template_Repository_Test extends WP_UnitTestCase {

	/**
	 * The repository.
	 *
	 * @var Wpdb_Hall_Template_Repository
	 */
	private Wpdb_Hall_Template_Repository $templates;

	/**
	 * Sets up the repository.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		$this->templates = new Wpdb_Hall_Template_Repository( $wpdb );
	}

	/**
	 * Tests that loading the plugin created the table with the planned columns.
	 */
	public function test_migration_created_the_table(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check.
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $wpdb->prefix . 'sd_hall_templates' ) );

		$this->assertSame( array( 'id', 'name', 'description', 'layout', 'layout_schema', 'seat_count', 'version', 'created_at', 'updated_at' ), $columns );
	}

	/**
	 * Tests that all fields survive a round trip and the seat count is stored for listings.
	 */
	public function test_round_trip(): void {
		global $wpdb;

		$layout = Hall_Layout::from_array( Hall_Layout_Test::document() );
		$now    = new DateTimeImmutable( '2027-01-01 10:00:00 UTC' );
		$id     = $this->templates->insert( Hall_Template::create( 'Sokolovna', "Řádek 1\nŘádek 2", $layout, $now ) );

		$stored = $this->templates->find( $id );
		$this->assertNotNull( $stored );
		$this->assertSame( array( 'Sokolovna', "Řádek 1\nŘádek 2", 1 ), array( $stored->name, $stored->description, $stored->version ) );
		$this->assertEquals( $layout, $stored->layout );
		$this->assertSame( $now->getTimestamp(), $stored->created_at->getTimestamp() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stored column check.
		$this->assertSame( '14', $wpdb->get_var( $wpdb->prepare( 'SELECT seat_count FROM %i WHERE id = %d', $wpdb->prefix . 'sd_hall_templates', $id->value() ) ) );
	}

	/**
	 * Tests optimistic locking on update and delete.
	 */
	public function test_version_check(): void {
		$id     = $this->templates->insert( $this->template( 'Sál' ) );
		$loaded = $this->templates->find( $id );
		$this->assertNotNull( $loaded );

		$this->templates->update( $loaded->with_details( 'Sál 2', '', $loaded->layout, new DateTimeImmutable() ) );
		$this->assertSame( 2, $this->templates->find( $id )?->version );

		try {
			$this->templates->update( $loaded->with_details( 'Stale', '', $loaded->layout, new DateTimeImmutable() ) );
			$this->fail( 'Expected Concurrent_Modification.' );
		} catch ( Concurrent_Modification ) {
			$this->assertSame( 'Sál 2', $this->templates->find( $id )->name, 'Known to exist from the version check above.' );
		}

		$this->expectException( Concurrent_Modification::class );
		$this->templates->delete( $loaded );
	}

	/**
	 * Tests listing by name, paging and counting.
	 */
	public function test_list_and_count(): void {
		foreach ( array( 'Cecilka', 'Albertov', 'Bezruč' ) as $name ) {
			$this->templates->insert( $this->template( $name ) );
		}

		$this->assertSame( 3, $this->templates->count() );
		$this->assertSame( array( 'Albertov', 'Bezruč' ), array_map( static fn ( Hall_Template $template ): string => $template->name, $this->templates->list( 1, 2 ) ) );
		$this->assertSame( array( 'Cecilka' ), array_map( static fn ( Hall_Template $template ): string => $template->name, $this->templates->list( 2, 2 ) ) );
	}

	/**
	 * Tests that a stored layout that no longer validates is reported, not silently used.
	 */
	public function test_corrupt_layout_is_reported(): void {
		global $wpdb;

		$id = $this->templates->insert( $this->template( 'Sál' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Corrupt the row on purpose.
		$wpdb->update( $wpdb->prefix . 'sd_hall_templates', array( 'layout' => '{"schema":99}' ), array( 'id' => $id->value() ) );

		$this->expectException( RuntimeException::class );
		$this->templates->find( $id );
	}

	/**
	 * Tests that an unknown ID finds nothing.
	 */
	public function test_unknown_id(): void {
		$this->assertNull( $this->templates->find( new Hall_Template_Id( 999999 ) ) );
	}

	/**
	 * A template with an empty layout.
	 *
	 * @param string $name The name.
	 */
	private function template( string $name ): Hall_Template {
		return Hall_Template::create( $name, '', Hall_Layout::empty( 1000, 1000 ), new DateTimeImmutable() );
	}
}

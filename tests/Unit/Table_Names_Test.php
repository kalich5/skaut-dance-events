<?php
/**
 * Contains the Table_Names_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Infrastructure\Database\Table_Names;

/**
 * Tests the table name builder.
 *
 * @covers \SkautDance\Events\Infrastructure\Database\Table_Names
 */
final class Table_Names_Test extends TestCase {

	/**
	 * Tests that names use the given site prefix and the `sd_` suffix.
	 */
	public function test_uses_site_prefix(): void {
		$this->assertSame( 'wp_sd_events', ( new Table_Names( 'wp_' ) )->get( 'events' ) );
		$this->assertSame( 'custom_3_sd_order_items', ( new Table_Names( 'custom_3_' ) )->get( 'order_items' ) );
	}

	/**
	 * Tests that unsafe or malformed names are rejected.
	 *
	 * @dataProvider invalid_names
	 *
	 * @param string $name The short name.
	 */
	public function test_rejects_invalid_names( string $name ): void {
		$this->expectException( InvalidArgumentException::class );

		( new Table_Names( 'wp_' ) )->get( $name );
	}

	/**
	 * Invalid short names.
	 *
	 * @return array<string, array{string}>
	 */
	public static function invalid_names(): array {
		return array(
			'empty'     => array( '' ),
			'uppercase' => array( 'Events' ),
			'backtick'  => array( 'events`; DROP TABLE wp_users; --' ),
			'space'     => array( 'order items' ),
			'dash'      => array( 'order-items' ),
		);
	}
}

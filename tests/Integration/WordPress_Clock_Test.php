<?php
/**
 * Contains the WordPress_Clock_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use WP_UnitTestCase;

/**
 * Tests that the clock uses the site timezone.
 *
 * @covers \SkautDance\Events\Infrastructure\WordPress\WordPress_Clock
 */
final class WordPress_Clock_Test extends WP_UnitTestCase {

	/**
	 * Tests the site timezone and that the time is current.
	 */
	public function test_uses_site_timezone(): void {
		update_option( 'timezone_string', 'Europe/Prague' );

		$now = ( new WordPress_Clock() )->now();

		$this->assertSame( 'Europe/Prague', $now->getTimezone()->getName() );
		$this->assertEqualsWithDelta( time(), $now->getTimestamp(), 5 );
	}
}

<?php
/**
 * Tests of the overview arithmetic.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Admin\Overview_Screen;

/**
 * Tests the average order value (ADR-0033).
 *
 * @covers \SkautDance\Events\Admin\Overview_Screen
 */
final class Overview_Screen_Test extends TestCase {

	/**
	 * Tests rounding half up in minor units, and no orders.
	 */
	public function test_average(): void {
		$this->assertSame( 0, Overview_Screen::average( 0, 0 ) );
		$this->assertSame( 35000, Overview_Screen::average( 70000, 2 ) );
		$this->assertSame( 2, Overview_Screen::average( 5, 3 ), '1.67 rounds to 2.' );
		$this->assertSame( 2, Overview_Screen::average( 3, 2 ), '1.5 rounds up.' );
		$this->assertSame( 1, Overview_Screen::average( 4, 3 ), '1.33 rounds down.' );
	}
}

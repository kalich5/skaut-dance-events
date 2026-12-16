<?php
/**
 * Tests of the ticket codes.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Checkin;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Checkin\Ticket_Code;

/**
 * Tests the signed ticket codes (ADR-0046).
 *
 * @covers \SkautDance\Events\Application\Checkin\Ticket_Code
 */
final class Ticket_Code_Test extends TestCase {

	/**
	 * Tests that a code decodes on its site only and resists changes.
	 */
	public function test_codes(): void {
		$codes = new Ticket_Code( 'secret-a', 1 );
		$code  = $codes->encode( 12, 345 );

		$this->assertMatchesRegularExpression( '/^SDE1\.12\.345\.[A-Za-z0-9_-]{22}$/', $code );
		$this->assertSame(
			array(
				'event' => 12,
				'order' => 345,
			),
			$codes->decode( " {$code}\n" ),
			'A reader may add whitespace.'
		);
		$this->assertNull( $codes->decode( str_replace( '.345.', '.346.', $code ) ), 'Another ticket.' );
		$this->assertNull( $codes->decode( str_replace( 'SDE1.12.', 'SDE1.13.', $code ) ), 'Another event.' );
		$this->assertNull( ( new Ticket_Code( 'secret-a', 2 ) )->decode( $code ), 'Another site of the network.' );
		$this->assertNull( ( new Ticket_Code( 'secret-b', 1 ) )->decode( $code ), 'Another secret.' );
		$this->assertNull( $codes->decode( substr( $code, 0, -1 ) . ( str_ends_with( $code, 'A' ) ? 'B' : 'A' ) ), 'A changed signature.' );

		foreach ( array( '', 'SDE1', 'SDE1.0.1.' . str_repeat( 'A', 22 ), 'https://example.org', 'SDE1.1.1.' . str_repeat( 'A', 23 ) ) as $junk ) {
			$this->assertNull( $codes->decode( $junk ), $junk );
		}
	}
}

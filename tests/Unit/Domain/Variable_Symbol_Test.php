<?php
/**
 * Contains the Variable_Symbol_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Payment\Variable_Symbol;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Tests the variable symbol format (ADR-0005).
 *
 * @covers \SkautDance\Events\Domain\Payment\Variable_Symbol
 */
final class Variable_Symbol_Test extends TestCase {

	/**
	 * Tests building, formatting and parsing, including the sequence boundaries.
	 */
	public function test_round_trip(): void {
		$first = Variable_Symbol::from_parts( 2027, 1 );
		$last  = Variable_Symbol::from_parts( 2027, Variable_Symbol::MAX_SEQUENCE );

		$this->assertSame( '2027000001', (string) $first );
		$this->assertSame( '2027999999', (string) $last );
		$this->assertTrue( Variable_Symbol::from_string( '2027000001' )->equals( $first ) );
		$this->assertFalse( $first->equals( $last ) );
		$this->assertSame( 2027, Variable_Symbol::from_string( '2027000042' )->year() );
		$this->assertSame( 42, Variable_Symbol::from_string( '2027000042' )->sequence() );
	}

	/**
	 * Tests that malformed symbols are rejected.
	 *
	 * @dataProvider invalid_strings
	 *
	 * @param string $symbol The symbol.
	 */
	public function test_rejects_invalid_strings( string $symbol ): void {
		$this->expectException( Domain_Exception::class );

		Variable_Symbol::from_string( $symbol );
	}

	/**
	 * Malformed symbols.
	 *
	 * @return array<string, array{string}>
	 */
	public static function invalid_strings(): array {
		return array(
			'empty'            => array( '' ),
			'too short'        => array( '202700001' ),
			'too long'         => array( '20270000001' ),
			'zero sequence'    => array( '2027000000' ),
			'year too small'   => array( '1999000001' ),
			'letters'          => array( '2027A00001' ),
			'spaces'           => array( ' 2027000001' ),
			'trailing newline' => array( "2027000001\n" ),
			'sign'             => array( '+202700001' ),
			'unicode digits'   => array( '２０２７000001' ),
		);
	}

	/**
	 * Tests that out-of-range parts are rejected.
	 *
	 * @dataProvider invalid_parts
	 *
	 * @param int $year     The year.
	 * @param int $sequence The sequence.
	 */
	public function test_rejects_invalid_parts( int $year, int $sequence ): void {
		$this->expectException( Domain_Exception::class );

		Variable_Symbol::from_parts( $year, $sequence );
	}

	/**
	 * Out-of-range parts.
	 *
	 * @return array<string, array{int, int}>
	 */
	public static function invalid_parts(): array {
		return array(
			'zero sequence'     => array( 2027, 0 ),
			'sequence too high' => array( 2027, Variable_Symbol::MAX_SEQUENCE + 1 ),
			'year too small'    => array( 1999, 1 ),
			'year too large'    => array( 10000, 1 ),
		);
	}
}

<?php
/**
 * Contains the Money_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Tests money and currencies (ADR-0012).
 *
 * @covers \SkautDance\Events\Domain\Money\Money
 * @covers \SkautDance\Events\Domain\Money\Currency
 */
final class Money_Test extends TestCase {

	/**
	 * Tests that CZK is supported with two minor units.
	 */
	public function test_czk(): void {
		$czk = Currency::from_code( 'CZK' );

		$this->assertSame( 'CZK', $czk->code() );
		$this->assertSame( 2, $czk->minor_units() );
		$this->assertTrue( $czk->equals( Currency::czk() ) );
	}

	/**
	 * Tests that unsupported or malformed currency codes are rejected.
	 *
	 * @dataProvider unsupported_codes
	 *
	 * @param string $code The code.
	 */
	public function test_rejects_unsupported_currency( string $code ): void {
		$this->expectException( Domain_Exception::class );

		Currency::from_code( $code );
	}

	/**
	 * Unsupported currency codes.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unsupported_codes(): array {
		return array(
			'euro'      => array( 'EUR' ),
			'lowercase' => array( 'czk' ),
			'empty'     => array( '' ),
			'padded'    => array( ' CZK' ),
		);
	}

	/**
	 * Tests addition, subtraction, multiplication and comparison.
	 */
	public function test_arithmetic(): void {
		$price = $this->czk( 45000 );

		$this->assertSame( 135000, $price->multiply( 3 )->minor_amount() );
		$this->assertSame( 0, $price->multiply( 0 )->minor_amount() );
		$this->assertSame( 47550, $price->add( $this->czk( 2550 ) )->minor_amount() );
		$this->assertTrue( $price->subtract( $price )->is_zero() );
		$this->assertSame( -1, $this->czk( 1 )->compare( $this->czk( 2 ) ) );
		$this->assertSame( 0, $price->compare( $this->czk( 45000 ) ) );
		$this->assertSame( 1, $this->czk( 2 )->compare( $this->czk( 1 ) ) );
		$this->assertTrue( $price->equals( $this->czk( 45000 ) ) );
		$this->assertFalse( $price->equals( $this->czk( 45001 ) ) );
		$this->assertTrue( Money::zero( Currency::czk() )->is_zero() );
		$this->assertSame( 'CZK', $price->currency()->code() );
	}

	/**
	 * Tests that operations never yield an invalid amount.
	 *
	 * @dataProvider invalid_operations
	 *
	 * @param callable(): Money $operation The operation.
	 */
	public function test_rejects_invalid_operations( callable $operation ): void {
		$this->expectException( Domain_Exception::class );

		$operation();
	}

	/**
	 * Operations that must fail.
	 *
	 * @return array<string, array{callable(): Money}>
	 */
	public static function invalid_operations(): array {
		return array(
			'negative amount'     => array( static fn (): Money => new Money( -1, Currency::czk() ) ),
			'negative result'     => array( static fn (): Money => self::amount( 1 )->subtract( self::amount( 2 ) ) ),
			'negative quantity'   => array( static fn (): Money => self::amount( 1 )->multiply( -1 ) ),
			'addition overflow'   => array( static fn (): Money => self::amount( PHP_INT_MAX )->add( self::amount( 1 ) ) ),
			'multiplied overflow' => array( static fn (): Money => self::amount( intdiv( PHP_INT_MAX, 2 ) + 1 )->multiply( 2 ) ),
		);
	}

	/**
	 * Tests that the largest representable amounts still work.
	 */
	public function test_limits(): void {
		$this->assertSame( PHP_INT_MAX, $this->czk( PHP_INT_MAX - 1 )->add( $this->czk( 1 ) )->minor_amount() );
		$this->assertSame( intdiv( PHP_INT_MAX, 2 ) * 2, $this->czk( intdiv( PHP_INT_MAX, 2 ) )->multiply( 2 )->minor_amount() );
	}

	/**
	 * Tests that money has no float in its public interface.
	 */
	public function test_no_float_in_interface(): void {
		foreach ( ( new ReflectionClass( Money::class ) )->getMethods() as $method ) {
			$types = array( $method->getReturnType() );

			foreach ( $method->getParameters() as $parameter ) {
				$types[] = $parameter->getType();
			}

			foreach ( $types as $type ) {
				if ( $type instanceof ReflectionNamedType ) {
					$this->assertNotSame( 'float', $type->getName(), $method->getName() );
				}
			}
		}
	}

	/**
	 * An amount in CZK.
	 *
	 * @param int $minor_amount The amount in haléře.
	 */
	private function czk( int $minor_amount ): Money {
		return self::amount( $minor_amount );
	}

	/**
	 * An amount in CZK, for data providers.
	 *
	 * @param int $minor_amount The amount in haléře.
	 */
	private static function amount( int $minor_amount ): Money {
		return new Money( $minor_amount, Currency::czk() );
	}

	/**
	 * Tests exact decimal parsing and formatting.
	 */
	public function test_decimal(): void {
		$czk = Currency::czk();

		foreach ( array(
			'350'      => 35000,
			'350,5'    => 35050,
			'349.99'   => 34999,
			'2 500,00' => 250000,
			'0'        => 0,
			'0.01'     => 1,
		) as $value => $minor ) {
			$this->assertSame( $minor, Money::from_decimal( (string) $value, $czk )->minor_amount(), (string) $value );
		}

		$this->assertSame( '2500.00', ( new Money( 250000, $czk ) )->to_decimal() );
		$this->assertSame( '0.05', ( new Money( 5, $czk ) )->to_decimal() );

		foreach ( array( '', '-1', '1.234', '1e3', 'abc', '1,', '.5', '1234567890123' ) as $invalid ) {
			try {
				Money::from_decimal( $invalid, $czk );
				$this->fail( $invalid );
			} catch ( Domain_Exception ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}
}

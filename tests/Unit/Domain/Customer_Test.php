<?php
/**
 * Contains the Customer_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Invalid_Order;

/**
 * Tests the customer validation.
 *
 * @covers \SkautDance\Events\Domain\Order\Customer
 * @covers \SkautDance\Events\Domain\Order\Invalid_Order
 */
final class Customer_Test extends TestCase {

	/**
	 * Tests valid data.
	 */
	public function test_valid(): void {
		$customer = new Customer( 'Jana', 'Nováková', 'jana@example.org', '+420 777 123 456' );

		$this->assertSame( 'Nováková', $customer->last_name );
	}

	/**
	 * Tests invalid data.
	 *
	 * @dataProvider provide_invalid
	 *
	 * @param array{0: string, 1: string, 2: string, 3: string} $fields The fields.
	 * @param string                                            $field  The expected field.
	 * @param string                                            $code   The expected code.
	 */
	public function test_invalid( array $fields, string $field, string $code ): void {
		try {
			new Customer( ...$fields );
			$this->fail( 'Invalid data passed.' );
		} catch ( Invalid_Order $exception ) {
			$this->assertSame( array( $field, $code ), array( $exception->field, $exception->error_code ) );
		}
	}

	/**
	 * Invalid data.
	 *
	 * @return array<string, array{0: array{0: string, 1: string, 2: string, 3: string}, 1: string, 2: string}>
	 */
	public static function provide_invalid(): array {
		return array(
			'no first name'  => array( array( '', 'B', 'a@b.cz', '777123456' ), 'first_name', 'required' ),
			'long last name' => array( array( 'A', str_repeat( 'é', 101 ), 'a@b.cz', '777123456' ), 'last_name', 'too_long' ),
			'no email'       => array( array( 'A', 'B', '', '777123456' ), 'email', 'required' ),
			'bad email'      => array( array( 'A', 'B', 'a@', '777123456' ), 'email', 'invalid' ),
			'no phone'       => array( array( 'A', 'B', 'a@b.cz', '' ), 'phone', 'required' ),
			'short phone'    => array( array( 'A', 'B', 'a@b.cz', '12345' ), 'phone', 'invalid' ),
			'letters'        => array( array( 'A', 'B', 'a@b.cz', '777 abc 456' ), 'phone', 'invalid' ),
		);
	}
}

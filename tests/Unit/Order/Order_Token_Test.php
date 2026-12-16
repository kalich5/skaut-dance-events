<?php
/**
 * Tests of the guest order token.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Order;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Order\Order_Token;

/**
 * Tests the guest order token (ADR-0031).
 *
 * @covers \SkautDance\Events\Application\Order\Order_Token
 */
final class Order_Token_Test extends TestCase {

	/**
	 * Tests that a token verifies only for its key, site, order and symbol.
	 */
	public function test_verify(): void {
		$tokens = new Order_Token( 'secret' );
		$token  = $tokens->create( 1, 42, '2600001' );

		$this->assertMatchesRegularExpression( '/^42\.[0-9a-f]{64}$/', $token );
		$this->assertSame( 42, Order_Token::order_id( $token ) );
		$this->assertTrue( $tokens->verify( $token, 1, 42, '2600001' ) );
		$this->assertFalse( $tokens->verify( $token, 2, 42, '2600001' ), 'Another site.' );
		$this->assertFalse( $tokens->verify( $token, 1, 42, '2600002' ), 'Another symbol.' );
		$this->assertFalse( ( new Order_Token( 'other' ) )->verify( $token, 1, 42, '2600001' ), 'Another key.' );
		$this->assertFalse( $tokens->verify( '43' . substr( $token, 2 ), 1, 43, '2600001' ), 'Another order.' );
		$this->assertSame( 0, Order_Token::order_id( '42.abc' ) );
		$this->assertSame( 0, Order_Token::order_id( '0.' . str_repeat( 'a', 64 ) ) );
	}
}

<?php
/**
 * Contains the Order_Token class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Order;

/**
 * The secret of a guest order link (ADR-0031): `<order id>.<HMAC-SHA256>` over the site, order and variable symbol.
 * Nothing is stored; without the key a token can be neither guessed nor derived.
 */
final class Order_Token {

	/**
	 * Constructs the token service.
	 *
	 * @param string $key The secret key.
	 */
	public function __construct( private readonly string $key ) {}

	/**
	 * The token of an order.
	 *
	 * @param int    $site            The site.
	 * @param int    $order_id        The order.
	 * @param string $variable_symbol The order's symbol.
	 */
	public function create( int $site, int $order_id, string $variable_symbol ): string {
		return $order_id . '.' . $this->mac( $site, $order_id, $variable_symbol );
	}

	/**
	 * The order a token names, without verifying it, or 0 when it is malformed.
	 *
	 * @param string $token The token.
	 */
	public static function order_id( string $token ): int {
		return 1 === preg_match( '/^([1-9]\d{0,18})\.[0-9a-f]{64}$/', $token, $matches ) ? (int) $matches[1] : 0;
	}

	/**
	 * Whether a token belongs to the order.
	 *
	 * @param string $token           The token.
	 * @param int    $site            The site.
	 * @param int    $order_id        The order.
	 * @param string $variable_symbol The order's symbol.
	 */
	public function verify( string $token, int $site, int $order_id, string $variable_symbol ): bool {
		return hash_equals( $this->create( $site, $order_id, $variable_symbol ), $token );
	}

	/**
	 * The MAC.
	 *
	 * @param int    $site            The site.
	 * @param int    $order_id        The order.
	 * @param string $variable_symbol The symbol.
	 */
	private function mac( int $site, int $order_id, string $variable_symbol ): string {
		return hash_hmac( 'sha256', 'order|' . $site . '|' . $order_id . '|' . $variable_symbol, $this->key );
	}
}

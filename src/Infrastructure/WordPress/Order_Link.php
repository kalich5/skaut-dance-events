<?php
/**
 * Contains the Order_Link class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Application\Order\Order_Token;

/**
 * The guest order link of the current site (ADR-0031): the page chosen in Settings with the signed token.
 */
final class Order_Link {

	public const PAGE_OPTION = 'skaut_dance_events_order_page';

	public const PARAM = 'sde_order';

	/**
	 * How long after the event ends the link works.
	 */
	public const VALID_AFTER_EVENT = '+30 days';

	/**
	 * The token service with the site's key.
	 */
	public static function tokens(): Order_Token {
		return new Order_Token( wp_salt( 'auth' ) . '|skaut-dance-events-order' );
	}

	/**
	 * The link of an order, or empty when no order page is published.
	 *
	 * @param int    $order_id        The order.
	 * @param string $variable_symbol The order's symbol.
	 */
	public static function url( int $order_id, string $variable_symbol ): string {
		$page = self::page();

		if ( 0 === $page ) {
			return '';
		}

		return add_query_arg( self::PARAM, self::tokens()->create( get_current_blog_id(), $order_id, $variable_symbol ), (string) get_permalink( $page ) );
	}

	/**
	 * The published order page, or 0.
	 */
	public static function page(): int {
		$page = absint( get_option( self::PAGE_OPTION, 0 ) );

		return $page > 0 && 'publish' === get_post_status( $page ) ? $page : 0;
	}
}

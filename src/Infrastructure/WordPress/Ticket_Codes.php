<?php
/**
 * Contains the Ticket_Codes class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Application\Checkin\Ticket_Code;

/**
 * The order codes of the current site (ADR-0046, ADR-0047), keyed like the order links (ADR-0031).
 */
final class Ticket_Codes {

	/**
	 * The codec of the current site.
	 */
	public static function codec(): Ticket_Code {
		return new Ticket_Code( wp_salt( 'auth' ) . '|skaut-dance-events-ticket', get_current_blog_id() );
	}

	/**
	 * The QR code of an order as an inline SVG image.
	 *
	 * @param int $event The event.
	 * @param int $order The order.
	 */
	public static function svg_uri( int $event, int $order ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An inline image.
		return 'data:image/svg+xml;base64,' . base64_encode( Qr_Code::svg( self::codec()->encode( $event, $order ) ) );
	}
}

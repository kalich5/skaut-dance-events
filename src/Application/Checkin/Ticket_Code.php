<?php
/**
 * Contains the Ticket_Code class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Checkin;

/**
 * The text in the QR code of an order (ADR-0046, ADR-0047): `SDE1.<event>.<order>.<signature>`. The signature is
 * an HMAC-SHA256 over the site, event and order with the site's secret, cut to 128 bits, so codes cannot be guessed
 * or moved to another site. The order's state is read on every scan; the code itself grants nothing.
 */
final class Ticket_Code {

	private const PREFIX = 'SDE1';

	/**
	 * Constructs the codec.
	 *
	 * @param string $secret The site's secret.
	 * @param int    $site   The site.
	 */
	public function __construct( private readonly string $secret, private readonly int $site ) {}

	/**
	 * The code of an order.
	 *
	 * @param int $event The event.
	 * @param int $order The order.
	 */
	public function encode( int $event, int $order ): string {
		return self::PREFIX . '.' . $event . '.' . $order . '.' . $this->sign( $event, $order );
	}

	/**
	 * The event and order of a genuine code, or null.
	 *
	 * @param string $code The scanned text.
	 *
	 * @return array{event: int, order: int}|null
	 */
	public function decode( string $code ): ?array {
		if ( 1 !== preg_match( '/^' . self::PREFIX . '\.([1-9]\d{0,9})\.([1-9]\d{0,9})\.([A-Za-z0-9_-]{22})$/', trim( $code ), $parts ) ) {
			return null;
		}

		$event = (int) $parts[1];
		$order = (int) $parts[2];

		return hash_equals( $this->sign( $event, $order ), $parts[3] ) ? array(
			'event' => $event,
			'order' => $order,
		) : null;
	}

	/**
	 * The signature, base64url without padding.
	 *
	 * @param int $event The event.
	 * @param int $order The order.
	 */
	private function sign( int $event, int $order ): string {
		$mac = substr( hash_hmac( 'sha256', $this->site . '|' . $event . '|' . $order, $this->secret, true ), 0, 16 );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url of a signature.
		return rtrim( strtr( base64_encode( $mac ), '+/', '-_' ), '=' );
	}
}

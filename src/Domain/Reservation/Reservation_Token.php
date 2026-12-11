<?php
/**
 * Contains the Reservation_Token class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Reservation;

/**
 * The secret that proves a visitor owns a reservation (ADR-0022): 256 random bits, stored only as a SHA-256 hash.
 */
final class Reservation_Token {

	/**
	 * A new token, 64 lowercase hex characters.
	 */
	public static function generate(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * The hash to store and look up, or null when the value cannot be a token.
	 *
	 * @param string $token The token from the client.
	 */
	public static function hash( string $token ): ?string {
		return 1 === preg_match( '/^[0-9a-f]{64}$/', $token ) ? hash( 'sha256', $token ) : null;
	}
}

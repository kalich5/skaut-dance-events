<?php
/**
 * Contains the Rest_Api class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

use WP_Error;
use WP_REST_Request;

/**
 * The shared parts of the plugin's REST API `skaut-dance-events/v1` (ADR-0021): namespace, ID routes and errors.
 * Within v1 fields are only added; removing or changing one means v2.
 */
final class Rest_Api {

	public const NAMESPACE = 'skaut-dance-events/v1';

	/**
	 * A route segment matching a positive database ID; other values never reach a callback.
	 */
	public const ID = '(?P<id>[1-9][0-9]{0,18})';

	/**
	 * The ID from a route built with ID.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public static function id( WP_REST_Request $request ): int {
		$id = $request->get_url_params()['id'] ?? '';

		return is_string( $id ) || is_int( $id ) ? (int) $id : 0;
	}

	/**
	 * A 404. Unknown and non-public records get the same one, so nothing tells them apart.
	 *
	 * @param string $message The message.
	 */
	public static function not_found( string $message ): WP_Error {
		return new WP_Error( 'sde_not_found', $message, array( 'status' => 404 ) );
	}

	/**
	 * A 400 for a malformed request.
	 *
	 * @param string $message The message.
	 */
	public static function bad_request( string $message ): WP_Error {
		return new WP_Error( 'sde_bad_request', $message, array( 'status' => 400 ) );
	}

	/**
	 * A 409 for a stale version.
	 *
	 * @param string $message The message.
	 */
	public static function conflict( string $message ): WP_Error {
		return new WP_Error( 'sde_conflict', $message, array( 'status' => 409 ) );
	}

	/**
	 * A 413 for a body over the limit.
	 *
	 * @param string $message The message.
	 */
	public static function too_large( string $message ): WP_Error {
		return new WP_Error( 'sde_too_large', $message, array( 'status' => 413 ) );
	}

	/**
	 * A 429 when a client tried too often; the caller adds `Retry-After`.
	 *
	 * @param string $message The message.
	 */
	public static function too_many( string $message ): WP_Error {
		return new WP_Error( 'sde_rate_limited', $message, array( 'status' => 429 ) );
	}

	/**
	 * A 422 for valid JSON with invalid values.
	 *
	 * @param string               $code    The error code, e.g. `sde_invalid_layout`.
	 * @param string               $message The message.
	 * @param array<string, mixed> $details What is wrong, e.g. `error` and `path`.
	 */
	public static function invalid( string $code, string $message, array $details ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 422 ) + $details );
	}
}

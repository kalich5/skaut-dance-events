<?php
/**
 * Contains the Invalid_Order class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Order;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Invalid checkout data. The field and a stable error code let the UI show a translated message.
 */
final class Invalid_Order extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param string $field      The field, e.g. `email` or `attendees.t1:3`.
	 * @param string $error_code The error: `required`, `too_long` or `invalid`.
	 */
	public function __construct( public readonly string $field, public readonly string $error_code ) {
		parent::__construct( sprintf( 'Invalid order %s: %s.', $field, $error_code ) );
	}
}

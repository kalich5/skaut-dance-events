<?php
/**
 * Contains the Invalid_Payment_Action class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use RuntimeException;

/**
 * A manual payment action that cannot be done.
 */
final class Invalid_Payment_Action extends RuntimeException {

	/**
	 * Constructs the exception.
	 *
	 * @param string $error_code `closed`, `symbol`, `currency`, `order_state` or `note`.
	 */
	public function __construct( public readonly string $error_code ) {
		parent::__construct( 'Invalid payment action: ' . $error_code );
	}
}

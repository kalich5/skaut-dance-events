<?php
/**
 * Contains the Invalid_Statement class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use RuntimeException;

/**
 * A bank statement file that cannot be imported at all.
 */
final class Invalid_Statement extends RuntimeException {

	/**
	 * Constructs the exception.
	 *
	 * @param string $error_code `header` (columns not found) or `too_many_rows`.
	 */
	public function __construct( public readonly string $error_code ) {
		parent::__construct( 'Invalid bank statement: ' . $error_code );
	}
}

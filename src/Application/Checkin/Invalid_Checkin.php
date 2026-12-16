<?php
/**
 * Contains the Invalid_Checkin class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Checkin;

use DomainException;

/**
 * A check-in that is not allowed, with a code for the screen.
 */
final class Invalid_Checkin extends DomainException {

	/**
	 * Constructs the exception.
	 *
	 * @param string $error_code `not_found`, `unpaid`, `duplicate` or `not_checked_in`.
	 */
	public function __construct( public readonly string $error_code ) {
		parent::__construct( 'Check-in refused: ' . $error_code );
	}
}

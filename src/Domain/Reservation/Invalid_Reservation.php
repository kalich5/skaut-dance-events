<?php
/**
 * Contains the Invalid_Reservation class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Reservation;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A reservation change the rules refuse: `not_on_sale`, `not_a_table`, `quantity`, `limit_exceeded` or `capacity`.
 */
final class Invalid_Reservation extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param string $error_code The reason.
	 */
	public function __construct( public readonly string $error_code ) {
		parent::__construct( sprintf( 'Invalid reservation: %s.', $error_code ) );
	}
}

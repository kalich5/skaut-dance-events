<?php
/**
 * Contains the Invalid_Ticket_Type class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A ticket type field, price selection or seat assignment is invalid.
 */
final class Invalid_Ticket_Type extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param string $field      The field, e.g. `price`.
	 * @param string $error_code The error, e.g. `required`.
	 */
	public function __construct( public readonly string $field, public readonly string $error_code ) {
		parent::__construct( sprintf( 'Invalid ticket type %s: %s.', $field, $error_code ) );
	}
}

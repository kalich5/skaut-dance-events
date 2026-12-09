<?php
/**
 * Contains the Invalid_Hall_Template class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An invalid hall template field.
 */
final class Invalid_Hall_Template extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param string $field      The field, e.g. `name`.
	 * @param string $error_code The error, e.g. `required`, `too_long`.
	 */
	public function __construct( public readonly string $field, public readonly string $error_code ) {
		parent::__construct( sprintf( 'Invalid hall template %s: %s.', $field, $error_code ) );
	}
}

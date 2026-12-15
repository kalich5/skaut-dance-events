<?php
/**
 * Contains the Invalid_Event class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Event;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Invalid event data. The field and a stable error code let the UI show a translated message.
 */
final class Invalid_Event extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param string $field      The field, e.g. `name`.
	 * @param string $error_code The error, e.g. `required`, `too_long`, `before_start`, `invalid_date`.
	 */
	public function __construct( public readonly string $field, public readonly string $error_code ) {
		parent::__construct( sprintf( 'Invalid event %s: %s.', $field, $error_code ) );
	}
}

<?php
/**
 * Contains the Invalid_Hall_Layout class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An invalid hall layout document. The path and a stable error code let the UI show a translated message.
 */
final class Invalid_Hall_Layout extends Domain_Exception {

	/**
	 * Constructs the exception.
	 *
	 * @param string $path       Where in the document, e.g. `objects.3.seats`; empty for the whole document.
	 * @param string $error_code The error, e.g. `required`, `out_of_range`, `duplicate`.
	 */
	public function __construct( public readonly string $path, public readonly string $error_code ) {
		parent::__construct( sprintf( 'Invalid hall layout at "%s": %s.', $path, $error_code ) );
	}
}

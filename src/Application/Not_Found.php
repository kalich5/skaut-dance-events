<?php
/**
 * Contains the Not_Found class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application;

use RuntimeException;

/**
 * A requested record does not exist on the current site.
 */
final class Not_Found extends RuntimeException {}

<?php
/**
 * Contains the Concurrent_Modification class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application;

use RuntimeException;

/**
 * Someone else changed the record since it was loaded (optimistic locking); the change was not saved.
 */
final class Concurrent_Modification extends RuntimeException {}

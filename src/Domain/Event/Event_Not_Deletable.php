<?php
/**
 * Contains the Event_Not_Deletable class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Event;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An attempt to delete an event that is past Preparing.
 */
final class Event_Not_Deletable extends Domain_Exception {}

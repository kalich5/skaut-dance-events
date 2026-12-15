<?php
/**
 * Contains the Event_Hall_Locked class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Hall;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An attempt to change the hall of an event whose sales have opened (ADR-0018).
 */
final class Event_Hall_Locked extends Domain_Exception {}

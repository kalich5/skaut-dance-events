<?php
/**
 * Contains the Ticket_Type_Locked class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * The change needs the event in Draft or Preparing: seat assignment, kind, deletion, lower capacity (ADR-0019).
 */
final class Ticket_Type_Locked extends Domain_Exception {}

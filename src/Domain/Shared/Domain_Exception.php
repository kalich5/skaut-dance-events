<?php
/**
 * Contains the Domain_Exception class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Shared;

use DomainException;

/**
 * A violated domain rule. Base class of all domain exceptions.
 */
class Domain_Exception extends DomainException {}

<?php
/**
 * Contains the Invalid_Bank_Account class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Payment;

use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * The text is not a valid Czech bank account number.
 */
final class Invalid_Bank_Account extends Domain_Exception {}

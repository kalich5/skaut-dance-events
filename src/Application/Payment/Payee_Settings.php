<?php
/**
 * Contains the Payee_Settings interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Payment;

use DateTimeZone;
use SkautDance\Events\Domain\Payment\Bank_Account;

/**
 * Where the current site receives payments (ADR-0026).
 */
interface Payee_Settings {

	/**
	 * The bank account, or null when none is configured (or it is invalid).
	 */
	public function account(): ?Bank_Account;

	/**
	 * The account holder shown to customers; may be empty.
	 */
	public function holder(): string;

	/**
	 * The site timezone, for the due date.
	 */
	public function timezone(): DateTimeZone;
}

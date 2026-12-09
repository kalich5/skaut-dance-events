<?php
/**
 * Contains the Clock interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application;

use DateTimeImmutable;

/**
 * The current time. Use cases ask the clock; domain code receives times as arguments.
 */
interface Clock {

	/**
	 * The current time in the site timezone.
	 */
	public function now(): DateTimeImmutable;
}

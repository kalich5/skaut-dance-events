<?php
/**
 * Contains the WordPress_Clock class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use DateTimeImmutable;
use SkautDance\Events\Application\Clock;

/**
 * The current time in the site timezone, as configured in WordPress.
 */
final class WordPress_Clock implements Clock {

	/**
	 * The current time in the site timezone.
	 */
	public function now(): DateTimeImmutable {
		return current_datetime();
	}
}

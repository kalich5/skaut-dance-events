<?php
/**
 * Contains the Fixed_Clock class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Event;

use DateTimeImmutable;
use SkautDance\Events\Application\Clock;

/**
 * A clock that returns a set time.
 */
final class Fixed_Clock implements Clock {

	/**
	 * Constructs the clock.
	 *
	 * @param DateTimeImmutable $now The time.
	 */
	public function __construct( public DateTimeImmutable $now ) {}

	/**
	 * The set time.
	 */
	public function now(): DateTimeImmutable {
		return $this->now;
	}
}

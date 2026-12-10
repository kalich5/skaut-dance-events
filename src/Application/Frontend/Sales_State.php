<?php
/**
 * Contains the Sales_State enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Frontend;

use DateTimeImmutable;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Status;

/**
 * What the public is told about the sales of a public event (ADR-0020).
 */
enum Sales_State: string {

	case Open        = 'open';
	case Not_Started = 'not_started';
	case Paused      = 'paused';
	case Ended       = 'ended';

	/**
	 * The state of a public event (Sales Open, Sales Paused or Closed).
	 *
	 * @param Event             $event The event.
	 * @param DateTimeImmutable $now   The current time.
	 */
	public static function of( Event $event, DateTimeImmutable $now ): self {
		return match ( true ) {
			Event_Status::Closed === $event->status => self::Ended,
			Event_Status::Sales_Paused === $event->status => self::Paused,
			null !== $event->data->sales_start && $now < $event->data->sales_start => self::Not_Started,
			null !== $event->data->sales_end && $now >= $event->data->sales_end => self::Ended,
			default => self::Open,
		};
	}
}

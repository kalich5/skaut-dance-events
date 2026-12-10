<?php
/**
 * Contains the Event_Hall_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Hall;

use DateTimeImmutable;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Hall\Event_Hall;
use SkautDance\Events\Domain\Hall\Event_Seat;

/**
 * Stores the hall snapshots and seats of the current site's events.
 */
interface Event_Hall_Repository {

	/**
	 * The hall of an event, or null.
	 *
	 * @param Event_Id $event_id The event.
	 */
	public function find( Event_Id $event_id ): ?Event_Hall;

	/**
	 * The stored seats of an event, in layout order.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<Event_Seat>
	 */
	public function seats( Event_Id $event_id ): array;

	/**
	 * Replaces the hall and seats of an event, or removes them, and increments the event version, all or nothing.
	 * Seats of objects that still exist keep their ticket type.
	 *
	 * @param Event             $event The event with the version it was loaded with.
	 * @param Event_Hall|null   $hall  The new hall, or null to remove it.
	 * @param DateTimeImmutable $now   The current time.
	 *
	 * @throws Concurrent_Modification If the event changed or left Draft/Preparing in the meantime; nothing is written.
	 */
	public function replace( Event $event, ?Event_Hall $hall, DateTimeImmutable $now ): void;

	/**
	 * Assigns ticket types to tables and standalone seats and increments the event version, all or nothing. Objects
	 * left out become unassigned.
	 *
	 * @param Event              $event The event with the version it was loaded with.
	 * @param array<string, int> $types The ticket type ID per object ID.
	 * @param DateTimeImmutable  $now   The current time.
	 *
	 * @throws Concurrent_Modification If the event changed or left Draft/Preparing in the meantime; nothing is written.
	 */
	public function assign_types( Event $event, array $types, DateTimeImmutable $now ): void;
}

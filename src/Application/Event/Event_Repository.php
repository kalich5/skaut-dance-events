<?php
/**
 * Contains the Event_Repository interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Event;

use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;

/**
 * Stores the events of the current site.
 */
interface Event_Repository {

	/**
	 * The event with an ID, or null when the current site has none.
	 *
	 * @param Event_Id $id The ID.
	 */
	public function find( Event_Id $id ): ?Event;

	/**
	 * A page of events, newest start first.
	 *
	 * @param Event_Status|null $status   Only events in this status, or all.
	 * @param int               $page     The page, starting at 1.
	 * @param int               $per_page The page size.
	 *
	 * @return list<Event>
	 */
	public function list( ?Event_Status $status, int $page, int $per_page ): array;

	/**
	 * The number of events.
	 *
	 * @param Event_Status|null $status Only events in this status, or all.
	 */
	public function count( ?Event_Status $status ): int;

	/**
	 * Stores a new event.
	 *
	 * @param Event $event The event without an ID.
	 */
	public function insert( Event $event ): Event_Id;

	/**
	 * Stores a changed event and increments its version.
	 *
	 * @param Event $event The event with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored version differs.
	 */
	public function update( Event $event ): void;

	/**
	 * Deletes an event that is still deletable.
	 *
	 * @param Event $event The event with the version it was loaded with.
	 *
	 * @throws Concurrent_Modification If the stored event changed or is no longer deletable.
	 */
	public function delete( Event $event ): void;
}

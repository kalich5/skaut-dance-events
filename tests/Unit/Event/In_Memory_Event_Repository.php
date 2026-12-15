<?php
/**
 * Contains the In_Memory_Event_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Event;

use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;

/**
 * An event repository in memory with the same versioning contract as the database one.
 */
final class In_Memory_Event_Repository implements Event_Repository {

	/**
	 * The stored events by ID.
	 *
	 * @var array<int, Event>
	 */
	public array $events = array();

	/**
	 * Finds an event.
	 *
	 * @param Event_Id $id The ID.
	 */
	public function find( Event_Id $id ): ?Event {
		return $this->events[ $id->value() ] ?? null;
	}

	/**
	 * Lists events.
	 *
	 * @param Event_Status|null $status   The status filter.
	 * @param int               $page     The page.
	 * @param int               $per_page The page size.
	 *
	 * @return list<Event>
	 */
	public function list( ?Event_Status $status, int $page, int $per_page ): array {
		$events = array_values( array_filter( $this->events, static fn ( Event $event ): bool => null === $status || $event->status === $status ) );

		return array_slice( $events, ( $page - 1 ) * $per_page, $per_page );
	}

	/**
	 * Counts events.
	 *
	 * @param Event_Status|null $status The status filter.
	 */
	public function count( ?Event_Status $status ): int {
		return count( $this->list( $status, 1, PHP_INT_MAX ) );
	}

	/**
	 * Stores a new event.
	 *
	 * @param Event $event The event.
	 */
	public function insert( Event $event ): Event_Id {
		$id                           = new Event_Id( count( $this->events ) + 1 );
		$this->events[ $id->value() ] = new Event( $id, $event->data, $event->status, $event->version, $event->created_at, $event->updated_at );

		return $id;
	}

	/**
	 * Stores a changed event.
	 *
	 * @param Event $event The event.
	 *
	 * @throws Concurrent_Modification If the version differs.
	 */
	public function update( Event $event ): void {
		$id                  = $this->stored( $event );
		$this->events[ $id ] = new Event( new Event_Id( $id ), $event->data, $event->status, $event->version + 1, $event->created_at, $event->updated_at );
	}

	/**
	 * Deletes an event.
	 *
	 * @param Event $event The event.
	 *
	 * @throws Concurrent_Modification If the version differs or the event is not deletable.
	 */
	public function delete( Event $event ): void {
		$id = $this->stored( $event );

		if ( ! $this->events[ $id ]->status->is_deletable() ) {
			throw new Concurrent_Modification( 'Not deletable.' );
		}

		unset( $this->events[ $id ] );
	}

	/**
	 * The ID of the stored event with the same version.
	 *
	 * @param Event $event The event.
	 *
	 * @throws Concurrent_Modification If there is none.
	 */
	private function stored( Event $event ): int {
		if ( null === $event->id ) {
			throw new Concurrent_Modification( 'Not stored.' );
		}

		$stored = $this->find( $event->id );

		if ( null === $stored || $stored->version !== $event->version ) {
			throw new Concurrent_Modification( 'Changed.' );
		}

		return $event->id->value();
	}
}

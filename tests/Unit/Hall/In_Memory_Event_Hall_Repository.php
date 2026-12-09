<?php
/**
 * Contains the In_Memory_Event_Hall_Repository class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Hall;

use DateTimeImmutable;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Event_Hall_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Hall\Event_Hall;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;

/**
 * Event halls in memory, with the same version and status check as the database.
 */
final class In_Memory_Event_Hall_Repository implements Event_Hall_Repository {

	/**
	 * The halls by event ID.
	 *
	 * @var array<int, Event_Hall>
	 */
	public array $halls = array();

	/**
	 * Constructs the repository.
	 *
	 * @param In_Memory_Event_Repository $events The events whose version is incremented.
	 */
	public function __construct( private readonly In_Memory_Event_Repository $events ) {}

	/**
	 * The hall of an event, or null.
	 *
	 * @param Event_Id $event_id The event.
	 */
	public function find( Event_Id $event_id ): ?Event_Hall {
		return $this->halls[ $event_id->value() ] ?? null;
	}

	/**
	 * The seats of an event.
	 *
	 * @param Event_Id $event_id The event.
	 *
	 * @return list<\SkautDance\Events\Domain\Hall\Event_Seat>
	 */
	public function seats( Event_Id $event_id ): array {
		return $this->find( $event_id )?->seats() ?? array();
	}

	/**
	 * Replaces or removes the hall and increments the event version.
	 *
	 * @param Event             $event The event as loaded.
	 * @param Event_Hall|null   $hall  The hall, or null.
	 * @param DateTimeImmutable $now   The current time.
	 *
	 * @throws Concurrent_Modification If the event changed or left Draft/Preparing.
	 */
	public function replace( Event $event, ?Event_Hall $hall, DateTimeImmutable $now ): void {
		$stored = null === $event->id ? null : $this->events->find( $event->id );

		if ( null === $stored || $stored->version !== $event->version || ! $stored->status->allows_hall_change() ) {
			throw new Concurrent_Modification( 'Changed.' );
		}

		$this->events->update( $stored );

		$id = $stored->id?->value() ?? 0;

		if ( null === $hall ) {
			unset( $this->halls[ $id ] );
		} else {
			$this->halls[ $id ] = $hall;
		}
	}
}

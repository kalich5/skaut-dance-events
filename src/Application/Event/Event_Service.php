<?php
/**
 * Contains the Event_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Event;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Not_Deletable;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Event\Invalid_Event_Transition;

/**
 * Event use cases. Callers check capabilities; this class enforces the business rules.
 */
final class Event_Service {

	/**
	 * Constructs the service.
	 *
	 * @param Event_Repository $events The events of the current site.
	 * @param Clock            $clock  The clock.
	 */
	public function __construct( private readonly Event_Repository $events, private readonly Clock $clock ) {}

	/**
	 * Creates a Draft event.
	 *
	 * @param Event_Data $data The editable fields.
	 */
	public function create( Event_Data $data ): Event_Id {
		return $this->events->insert( Event::create( $data, $this->clock->now() ) );
	}

	/**
	 * Changes the editable fields.
	 *
	 * @param Event_Id   $id      The event.
	 * @param int        $version The version the editor loaded.
	 * @param Event_Data $data    The new fields.
	 *
	 * @throws Not_Found If the event does not exist.
	 * @throws Concurrent_Modification If the event changed in the meantime.
	 */
	public function update( Event_Id $id, int $version, Event_Data $data ): void {
		$this->events->update( $this->load( $id, $version )->with_data( $data, $this->clock->now() ) );
	}

	/**
	 * Moves the event to another status.
	 *
	 * @param Event_Id     $id      The event.
	 * @param int          $version The version the editor loaded.
	 * @param Event_Status $status  The new status.
	 *
	 * @throws Not_Found If the event does not exist.
	 * @throws Concurrent_Modification If the event changed in the meantime.
	 * @throws Invalid_Event_Transition If the transition is not allowed.
	 */
	public function change_status( Event_Id $id, int $version, Event_Status $status ): void {
		$this->events->update( $this->load( $id, $version )->with_status( $status, $this->clock->now() ) );
	}

	/**
	 * Deletes an event in Draft or Preparing.
	 *
	 * @param Event_Id $id      The event.
	 * @param int      $version The version the editor loaded.
	 *
	 * @throws Not_Found If the event does not exist.
	 * @throws Concurrent_Modification If the event changed in the meantime.
	 * @throws Event_Not_Deletable If the event is past Preparing.
	 */
	public function delete( Event_Id $id, int $version ): void {
		$event = $this->load( $id, $version );
		$event->assert_deletable();
		$this->events->delete( $event );
	}

	/**
	 * Loads an event and checks that it is the version the editor saw.
	 *
	 * @param Event_Id $id      The event.
	 * @param int      $version The expected version.
	 *
	 * @throws Not_Found If the event does not exist.
	 * @throws Concurrent_Modification If the version differs.
	 */
	private function load( Event_Id $id, int $version ): Event {
		$event = $this->events->find( $id );

		if ( null === $event ) {
			throw new Not_Found( 'Event not found.' );
		}

		if ( $event->version !== $version ) {
			throw new Concurrent_Modification( 'The event was changed in the meantime.' );
		}

		return $event;
	}
}

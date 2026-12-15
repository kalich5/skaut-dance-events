<?php
/**
 * Contains the Event_Hall_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Hall;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Hall\Event_Hall;
use SkautDance\Events\Domain\Hall\Event_Hall_Locked;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;

/**
 * Assigns, replaces and removes the hall snapshot of an event (ADR-0018).
 */
final class Event_Hall_Service {

	/**
	 * Constructs the service.
	 *
	 * @param Event_Repository         $events    The events.
	 * @param Hall_Template_Repository $templates The hall templates.
	 * @param Event_Hall_Repository    $halls     The event halls.
	 * @param Clock                    $clock     The clock.
	 */
	public function __construct(
		private readonly Event_Repository $events,
		private readonly Hall_Template_Repository $templates,
		private readonly Event_Hall_Repository $halls,
		private readonly Clock $clock
	) {}

	/**
	 * Copies a template into an event, replacing any hall it had.
	 *
	 * @param Event_Id         $event_id    The event.
	 * @param int              $version     The event version the user loaded.
	 * @param Hall_Template_Id $template_id The template.
	 *
	 * @throws Not_Found If the template does not exist on this site; also Not_Found for the event, Concurrent_Modification
	 *                   if it changed in the meantime and Event_Hall_Locked once sales opened.
	 */
	public function assign( Event_Id $event_id, int $version, Hall_Template_Id $template_id ): void {
		$event    = $this->changeable( $event_id, $version );
		$template = $this->templates->find( $template_id );

		if ( null === $template ) {
			throw new Not_Found( 'Hall template not found.' );
		}

		$now = $this->clock->now();
		$this->halls->replace( $event, Event_Hall::from_template( $event_id, $template, $now ), $now );
	}

	/**
	 * Removes the hall of an event.
	 *
	 * @param Event_Id $event_id The event.
	 * @param int      $version  The event version the user loaded.
	 *
	 * @throws Not_Found If the event does not exist on this site.
	 * @throws Concurrent_Modification If the event changed in the meantime; Event_Hall_Locked once sales opened.
	 */
	public function remove( Event_Id $event_id, int $version ): void {
		$this->halls->replace( $this->changeable( $event_id, $version ), null, $this->clock->now() );
	}

	/**
	 * The event if it exists, matches the loaded version and still allows hall changes.
	 *
	 * @param Event_Id $event_id The event.
	 * @param int      $version  The loaded version.
	 *
	 * @throws Not_Found If the event does not exist.
	 * @throws Concurrent_Modification If the version differs.
	 * @throws Event_Hall_Locked If sales opened.
	 */
	private function changeable( Event_Id $event_id, int $version ): Event {
		$event = $this->events->find( $event_id );

		if ( null === $event ) {
			throw new Not_Found( 'Event not found.' );
		}

		if ( $event->version !== $version ) {
			throw new Concurrent_Modification( 'The event was changed in the meantime.' );
		}

		if ( ! $event->status->allows_hall_change() ) {
			throw new Event_Hall_Locked( 'The hall of an event cannot change once sales opened.' );
		}

		return $event;
	}
}

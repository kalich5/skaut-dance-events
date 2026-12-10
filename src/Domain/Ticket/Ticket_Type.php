<?php
/**
 * Contains the Ticket_Type class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Ticket;

use DateTimeImmutable;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * A ticket type of one event, e.g. Standard, VIP or Standing (ADR-0019).
 */
final class Ticket_Type {

	/**
	 * Constructs the ticket type.
	 *
	 * @param Ticket_Type_Id|null $id         The ID, or null before it is stored.
	 * @param Event_Id            $event_id   The event.
	 * @param Ticket_Type_Data    $data       The editable fields.
	 * @param int                 $version    The version for optimistic locking, from 1.
	 * @param DateTimeImmutable   $created_at When it was created.
	 * @param DateTimeImmutable   $updated_at When it was last changed.
	 *
	 * @throws Domain_Exception If the version is not positive.
	 */
	public function __construct(
		public readonly ?Ticket_Type_Id $id,
		public readonly Event_Id $event_id,
		public readonly Ticket_Type_Data $data,
		public readonly int $version,
		public readonly DateTimeImmutable $created_at,
		public readonly DateTimeImmutable $updated_at
	) {
		if ( $version < 1 ) {
			throw new Domain_Exception( 'A ticket type version must be positive.' );
		}
	}

	/**
	 * A new ticket type. Types can be added in any event status.
	 *
	 * @param Event_Id          $event_id The event.
	 * @param Ticket_Type_Data  $data     The fields.
	 * @param DateTimeImmutable $now      The current time.
	 */
	public static function create( Event_Id $event_id, Ticket_Type_Data $data, DateTimeImmutable $now ): self {
		return new self( null, $event_id, $data, 1, $now, $now );
	}

	/**
	 * The type with new fields. After sales opened, the kind cannot change and a capacity cannot go down.
	 *
	 * @param Ticket_Type_Data  $data   The new fields.
	 * @param Event_Status      $status The current event status.
	 * @param DateTimeImmutable $now    The current time.
	 *
	 * @throws Ticket_Type_Locked If the change needs the event in Draft or Preparing.
	 */
	public function with_data( Ticket_Type_Data $data, Event_Status $status, DateTimeImmutable $now ): self {
		if ( ! $status->allows_hall_change() && ( $data->kind !== $this->data->kind || ( $data->capacity ?? 0 ) < ( $this->data->capacity ?? 0 ) ) ) {
			throw new Ticket_Type_Locked( 'The kind and a lower capacity need the event before sales.' );
		}

		return new self( $this->id, $this->event_id, $data, $this->version, $this->created_at, $now );
	}

	/**
	 * Stops unless the type may be deleted in this event status.
	 *
	 * @param Event_Status $status The current event status.
	 *
	 * @throws Ticket_Type_Locked If sales opened.
	 */
	public function assert_deletable( Event_Status $status ): void {
		if ( ! $status->allows_hall_change() ) {
			throw new Ticket_Type_Locked( 'A ticket type cannot be deleted once sales opened.' );
		}
	}

	/**
	 * Whether the type can be sold now: active, the event is on sale and the time is in the type's own window.
	 *
	 * @param Event             $event The event of this type.
	 * @param DateTimeImmutable $now   The current time.
	 */
	public function is_on_sale( Event $event, DateTimeImmutable $now ): bool {
		return $this->data->active
			&& $event->is_on_sale( $now )
			&& ( null === $this->data->sales_start || $now >= $this->data->sales_start )
			&& ( null === $this->data->sales_end || $now < $this->data->sales_end );
	}
}

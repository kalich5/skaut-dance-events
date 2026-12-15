<?php
/**
 * Contains the Event class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Event;

use DateTimeImmutable;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * An event: the central business object (requirement 03). Immutable; changes return a new instance.
 */
final class Event {

	/**
	 * Constructs the event.
	 *
	 * @param Event_Id|null     $id         The ID, or null before the event is stored.
	 * @param Event_Data        $data       The editable fields.
	 * @param Event_Status      $status     The stored status.
	 * @param int               $version    The version for optimistic locking, starting at 1.
	 * @param DateTimeImmutable $created_at When the event was created.
	 * @param DateTimeImmutable $updated_at When the event was last changed.
	 *
	 * @throws Domain_Exception If the version is not positive.
	 */
	public function __construct(
		public readonly ?Event_Id $id,
		public readonly Event_Data $data,
		public readonly Event_Status $status,
		public readonly int $version,
		public readonly DateTimeImmutable $created_at,
		public readonly DateTimeImmutable $updated_at
	) {
		if ( $version < 1 ) {
			throw new Domain_Exception( 'An event version must be positive.' );
		}
	}

	/**
	 * A new event; it starts as Draft.
	 *
	 * @param Event_Data        $data The editable fields.
	 * @param DateTimeImmutable $now  The current time.
	 */
	public static function create( Event_Data $data, DateTimeImmutable $now ): self {
		return new self( null, $data, Event_Status::Draft, 1, $now, $now );
	}

	/**
	 * The event with new editable fields.
	 *
	 * @param Event_Data        $data The editable fields.
	 * @param DateTimeImmutable $now  The current time.
	 */
	public function with_data( Event_Data $data, DateTimeImmutable $now ): self {
		return new self( $this->id, $data, $this->status, $this->version, $this->created_at, $now );
	}

	/**
	 * The event in a new status.
	 *
	 * @param Event_Status      $status The new status.
	 * @param DateTimeImmutable $now    The current time.
	 *
	 * @throws Invalid_Event_Transition If the transition is not allowed.
	 */
	public function with_status( Event_Status $status, DateTimeImmutable $now ): self {
		return new self( $this->id, $this->data, $this->status->transition_to( $status ), $this->version, $this->created_at, $now );
	}

	/**
	 * Rejects deleting an event that may already have orders.
	 *
	 * @throws Event_Not_Deletable If the event is past Preparing.
	 */
	public function assert_deletable(): void {
		if ( ! $this->status->is_deletable() ) {
			throw new Event_Not_Deletable( 'Only events in Draft or Preparing can be deleted.' );
		}
	}

	/**
	 * Whether tickets can be sold now: Sales Open and inside the sales window.
	 *
	 * @param DateTimeImmutable $now The current time.
	 */
	public function is_on_sale( DateTimeImmutable $now ): bool {
		return Event_Status::Sales_Open === $this->status
			&& ( null === $this->data->sales_start || $now >= $this->data->sales_start )
			&& ( null === $this->data->sales_end || $now < $this->data->sales_end );
	}
}

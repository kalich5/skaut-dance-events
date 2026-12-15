<?php
/**
 * Contains the Event_Status enum.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Event;

/**
 * The stored status of an event and its allowed transitions (requirement 03, ADR-0014).
 *
 * Sold Out is not a status: it is derived from availability.
 */
enum Event_Status: string {

	case Draft        = 'draft';
	case Preparing    = 'preparing';
	case Sales_Open   = 'sales_open';
	case Sales_Paused = 'sales_paused';
	case Closed       = 'closed';
	case Archived     = 'archived';

	/**
	 * The statuses this status may move to.
	 *
	 * @return list<Event_Status>
	 */
	public function allowed_targets(): array {
		return match ( $this ) {
			self::Draft        => array( self::Preparing ),
			self::Preparing    => array( self::Draft, self::Sales_Open ),
			self::Sales_Open   => array( self::Sales_Paused, self::Closed ),
			self::Sales_Paused => array( self::Sales_Open, self::Closed ),
			self::Closed       => array( self::Archived, self::Sales_Paused ),
			self::Archived     => array( self::Closed ),
		};
	}

	/**
	 * Whether the event may move to a status.
	 *
	 * @param Event_Status $target The new status.
	 */
	public function can_transition_to( Event_Status $target ): bool {
		return in_array( $target, $this->allowed_targets(), true );
	}

	/**
	 * Moves the event to a status.
	 *
	 * @param Event_Status $target The new status.
	 *
	 * @throws Invalid_Event_Transition If the transition is not allowed.
	 */
	public function transition_to( Event_Status $target ): Event_Status {
		if ( ! $this->can_transition_to( $target ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Enum arguments, not output.
			throw new Invalid_Event_Transition( $this, $target );
		}

		return $target;
	}

	/**
	 * Whether an event in this status may be deleted: before sales, no orders or payments exist.
	 */
	public function is_deletable(): bool {
		return self::Draft === $this || self::Preparing === $this;
	}

	/**
	 * Whether the hall of an event in this status may be assigned, replaced or removed (ADR-0018): only before sales.
	 */
	public function allows_hall_change(): bool {
		return self::Draft === $this || self::Preparing === $this;
	}
}

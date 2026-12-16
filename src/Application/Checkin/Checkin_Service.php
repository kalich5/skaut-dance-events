<?php
/**
 * Contains the Checkin_Service class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Checkin;

use SkautDance\Events\Application\Clock;
use SkautDance\Events\Domain\Order\Order_Status;

/**
 * Checks tickets in at the door (ADR-0035): only tickets of paid orders, each once.
 */
final class Checkin_Service {

	public const CHECK_IN = 'check_in';

	public const UNDO = 'undo';

	/**
	 * Constructs the service.
	 *
	 * @param Checkin_Store $store The check-ins.
	 * @param Clock         $clock The clock.
	 */
	public function __construct( private readonly Checkin_Store $store, private readonly Clock $clock ) {}

	/**
	 * Checks a ticket in.
	 *
	 * @param int $item_id  The ticket.
	 * @param int $event_id The event shown to the operator; a ticket of another event is not found.
	 * @param int $operator The user.
	 *
	 * @throws Invalid_Checkin If the ticket is unknown, not paid or already checked in.
	 */
	public function check_in( int $item_id, int $event_id, int $operator ): void {
		$ticket = $this->store->ticket( $item_id );

		if ( null === $ticket || $event_id !== $ticket['event_id'] ) {
			throw new Invalid_Checkin( 'not_found' );
		}

		if ( Order_Status::Paid->value !== $ticket['order_status'] ) {
			throw new Invalid_Checkin( 'unpaid' );
		}

		$now = $this->clock->now();

		// The primary key decides between two operators scanning at once.
		if ( ! $this->store->add( $item_id, $event_id, $operator, $now ) ) {
			throw new Invalid_Checkin( 'duplicate' );
		}

		$this->store->log( $item_id, self::CHECK_IN, $operator, $now );
	}

	/**
	 * Undoes a check-in made by mistake.
	 *
	 * @param int $item_id  The ticket.
	 * @param int $event_id The event shown to the operator.
	 * @param int $operator The user.
	 *
	 * @throws Invalid_Checkin If the ticket is unknown or not checked in.
	 */
	public function undo( int $item_id, int $event_id, int $operator ): void {
		$ticket = $this->store->ticket( $item_id );

		if ( null === $ticket || $event_id !== $ticket['event_id'] ) {
			throw new Invalid_Checkin( 'not_found' );
		}

		if ( ! $this->store->remove( $item_id ) ) {
			throw new Invalid_Checkin( 'not_checked_in' );
		}

		$this->store->log( $item_id, self::UNDO, $operator, $this->clock->now() );
	}
}

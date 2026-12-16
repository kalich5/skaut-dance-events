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
	 * Checks in the ticket of a scanned code (ADR-0046) and says how it went: `checked_in`, `duplicate`, `unpaid`,
	 * `other_event` (a genuine code of another event) or `invalid` (no ticket of this site).
	 *
	 * @param Ticket_Code $codes    The site's codes.
	 * @param string      $code     The scanned text.
	 * @param int         $event_id The event at this door.
	 * @param int         $operator The user.
	 *
	 * @return array{result: string, item: int}
	 */
	public function scan( Ticket_Code $codes, string $code, int $event_id, int $operator ): array {
		$ticket = $codes->decode( $code );

		if ( null === $ticket ) {
			return array(
				'result' => 'invalid',
				'item'   => 0,
			);
		}

		if ( $event_id !== $ticket['event'] ) {
			return array(
				'result' => 'other_event',
				'item'   => $ticket['item'],
			);
		}

		try {
			$this->check_in( $ticket['item'], $event_id, $operator );
			$result = 'checked_in';
		} catch ( Invalid_Checkin $exception ) {
			$result = 'not_found' === $exception->error_code ? 'invalid' : $exception->error_code;
		}

		return array(
			'result' => $result,
			'item'   => 'invalid' === $result ? 0 : $ticket['item'],
		);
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

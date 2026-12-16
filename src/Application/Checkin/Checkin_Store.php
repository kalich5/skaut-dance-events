<?php
/**
 * Contains the Checkin_Store interface.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Application\Checkin;

use DateTimeImmutable;

/**
 * Where check-ins live (ADR-0035): one per ticket (order item).
 */
interface Checkin_Store {

	/**
	 * The ticket's event and the status of its order, or null when there is no such ticket.
	 *
	 * @param int $item_id The ticket.
	 *
	 * @return array{event_id: int, order_status: string}|null
	 */
	public function ticket( int $item_id ): ?array;

	/**
	 * Records a check-in unless the ticket has one.
	 *
	 * @param int               $item_id  The ticket.
	 * @param int               $event_id The event.
	 * @param int               $operator The user.
	 * @param DateTimeImmutable $now      The time.
	 *
	 * @return bool False when the ticket was already checked in.
	 */
	public function add( int $item_id, int $event_id, int $operator, DateTimeImmutable $now ): bool;

	/**
	 * Removes a check-in.
	 *
	 * @param int $item_id The ticket.
	 *
	 * @return bool False when there was none.
	 */
	public function remove( int $item_id ): bool;

	/**
	 * Logs a check-in or its undo.
	 *
	 * @param int               $item_id  The ticket.
	 * @param string            $action   `check_in` or `undo`.
	 * @param int               $operator The user.
	 * @param DateTimeImmutable $now      The time.
	 */
	public function log( int $item_id, string $action, int $operator, DateTimeImmutable $now ): void;
}

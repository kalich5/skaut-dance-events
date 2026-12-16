<?php
/**
 * Contains the Wpdb_Checkin_Store class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Checkin\Checkin_Store;
use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * The check-ins of the current site in `sd_checkins` and `sd_checkin_log` (ADR-0035), with the search of the door list.
 */
final class Wpdb_Checkin_Store implements Checkin_Store {

	/**
	 * The most tickets a search shows.
	 */
	public const SEARCH_LIMIT = 50;

	/**
	 * Constructs the store.
	 *
	 * @param wpdb $wpdb The database.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * The ticket's event and order status.
	 *
	 * @param int $item_id The ticket.
	 *
	 * @return array{event_id: int, order_status: string}|null
	 */
	public function ticket( int $item_id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT i.event_id, o.status FROM %i i JOIN %i o ON o.id = i.order_id WHERE i.id = %d', $this->table( 'order_items' ), $this->table( 'orders' ), $item_id ) ?? '', ARRAY_A );

		return is_array( $row ) ? array(
			'event_id'     => (int) $row['event_id'],
			'order_status' => (string) $row['status'],
		) : null;
	}

	/**
	 * Records a check-in unless there is one; the primary key makes concurrent check-ins safe.
	 *
	 * @param int               $item_id  The ticket.
	 * @param int               $event_id The event.
	 * @param int               $operator The user.
	 * @param DateTimeImmutable $now      The time.
	 */
	public function add( int $item_id, int $event_id, int $operator, DateTimeImmutable $now ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		return 1 === $this->wpdb->query( $this->wpdb->prepare( 'INSERT IGNORE INTO %i (order_item_id, event_id, operator, checked_in_at) VALUES (%d, %d, %d, %s)', $this->table( 'checkins' ), $item_id, $event_id, $operator, self::utc( $now ) ) ?? '' );
	}

	/**
	 * Removes a check-in.
	 *
	 * @param int $item_id The ticket.
	 */
	public function remove( int $item_id ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		return 1 === $this->wpdb->query( $this->wpdb->prepare( 'DELETE FROM %i WHERE order_item_id = %d', $this->table( 'checkins' ), $item_id ) ?? '' );
	}

	/**
	 * Logs a check-in or its undo.
	 *
	 * @param int               $item_id  The ticket.
	 * @param string            $action   The action.
	 * @param int               $operator The user.
	 * @param DateTimeImmutable $now      The time.
	 */
	public function log( int $item_id, string $action, int $operator, DateTimeImmutable $now ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$this->wpdb->query( $this->wpdb->prepare( 'INSERT INTO %i (order_item_id, action, operator, created_at) VALUES (%d, %s, %d, %s)', $this->table( 'checkin_log' ), $item_id, $action, $operator, self::utc( $now ) ) ?? '' );
	}

	/**
	 * What the door sees of a scanned ticket: type, place, names, order status and its check-in.
	 *
	 * @param int $item_id The ticket.
	 *
	 * @return array<string, string|null>|null
	 */
	public function details( int $item_id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT i.id, i.order_id, i.type_name, i.seat_key, i.table_id, i.attendee_name, o.variable_symbol, o.first_name, o.last_name, o.status, c.checked_in_at, u.display_name AS operator FROM %i i JOIN %i o ON o.id = i.order_id LEFT JOIN %i c ON c.order_item_id = i.id LEFT JOIN %i u ON u.ID = c.operator WHERE i.id = %d', $this->table( 'order_items' ), $this->table( 'orders' ), $this->table( 'checkins' ), $this->wpdb->users, $item_id ) ?? '', ARRAY_A );

		return is_array( $row ) ? self::rows( array( $row ) )[0] : null;
	}

	/**
	 * The other tickets of the same order that are not checked in yet.
	 *
	 * @param int $item_id The ticket.
	 *
	 * @return list<int>
	 */
	public function pending( int $item_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$ids = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT i.id FROM %i i JOIN %i s ON s.order_id = i.order_id LEFT JOIN %i c ON c.order_item_id = i.id WHERE s.id = %d AND i.id <> %d AND c.order_item_id IS NULL ORDER BY i.id', $this->table( 'order_items' ), $this->table( 'order_items' ), $this->table( 'checkins' ), $item_id, $item_id ) ?? '' );

		return array_map( 'intval', $ids );
	}

	/**
	 * The event's tickets matching an attendee or buyer name, a variable symbol or a seat/table key.
	 *
	 * @param int    $event_id The event.
	 * @param string $search   The text, at least 2 characters.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function search( int $event_id, string $search ): array {
		$like = '%' . $this->wpdb->esc_like( $search ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT i.id, i.type_name, i.seat_key, i.table_id, i.attendee_name, o.variable_symbol, o.first_name, o.last_name, o.status, c.checked_in_at, u.display_name AS operator FROM %i i JOIN %i o ON o.id = i.order_id LEFT JOIN %i c ON c.order_item_id = i.id LEFT JOIN %i u ON u.ID = c.operator WHERE i.event_id = %d AND ( i.attendee_name LIKE %s OR CONCAT(o.first_name, ' ', o.last_name) LIKE %s OR o.variable_symbol = %s OR i.seat_key = %s OR i.table_id = %s OR i.seat_key LIKE %s ) ORDER BY o.last_name, o.first_name, i.id LIMIT %d", $this->table( 'order_items' ), $this->table( 'orders' ), $this->table( 'checkins' ), $this->wpdb->users, $event_id, $like, $like, $search, $search, $search, $this->wpdb->esc_like( $search ) . ':%', self::SEARCH_LIMIT ) ?? '', ARRAY_A );

		return self::rows( $rows );
	}

	/**
	 * A batch of the event's tickets with their check-in, by ID, for the export.
	 *
	 * @param int $event_id The event.
	 * @param int $after    The last exported ID.
	 * @param int $limit    The batch size.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function batch( int $event_id, int $after, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT i.id, i.type_name, i.seat_key, i.table_id, i.attendee_name, o.variable_symbol, o.first_name, o.last_name, o.status, c.checked_in_at, u.display_name AS operator FROM %i i JOIN %i o ON o.id = i.order_id LEFT JOIN %i c ON c.order_item_id = i.id LEFT JOIN %i u ON u.ID = c.operator WHERE i.event_id = %d AND i.id > %d ORDER BY i.id LIMIT %d', $this->table( 'order_items' ), $this->table( 'orders' ), $this->table( 'checkins' ), $this->wpdb->users, $event_id, $after, $limit ) ?? '', ARRAY_A );

		return self::rows( $rows );
	}

	/**
	 * Checked-in tickets and tickets of paid orders of an event.
	 *
	 * @param int $event_id The event.
	 *
	 * @return array{checked_in: int, paid: int}
	 */
	public function counts( int $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT COUNT(c.order_item_id) AS checked_in, COUNT(*) AS paid FROM %i i JOIN %i o ON o.id = i.order_id LEFT JOIN %i c ON c.order_item_id = i.id WHERE i.event_id = %d AND o.status = %s', $this->table( 'order_items' ), $this->table( 'orders' ), $this->table( 'checkins' ), $event_id, 'paid' ) ?? '', ARRAY_A );

		return array(
			'checked_in' => is_array( $row ) ? (int) $row['checked_in'] : 0,
			'paid'       => is_array( $row ) ? (int) $row['paid'] : 0,
		);
	}

	/**
	 * Result rows as strings.
	 *
	 * @param mixed $rows The result.
	 *
	 * @return list<array<string, string|null>>
	 */
	private static function rows( mixed $rows ): array {
		return is_array( $rows ) ? array_values( array_map( static fn ( mixed $row ): array => array_map( static fn ( mixed $value ): ?string => null === $value ? null : (string) $value, (array) $row ), $rows ) ) : array();
	}

	/**
	 * A time as stored.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private static function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A table of the current site.
	 *
	 * @param string $name The short name.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

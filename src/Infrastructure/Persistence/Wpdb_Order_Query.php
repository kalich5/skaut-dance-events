<?php
/**
 * Contains the Wpdb_Order_Query class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Persistence;

use SkautDance\Events\Infrastructure\Database\Table_Names;
use wpdb;

/**
 * Read-only order views for the admin of the current site: list, detail, items, payments, history, emails (ADR-0030).
 */
final class Wpdb_Order_Query {

	/**
	 * Constructs the query.
	 *
	 * @param wpdb $wpdb The database.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * A page of orders, newest first.
	 *
	 * @param int    $event_id The event, 0 for all.
	 * @param string $status   The status, empty for all.
	 * @param string $search   VS, name or email, may be empty.
	 * @param int    $page     The page, from 1.
	 * @param int    $per_page Orders per page.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function list( int $event_id, string $status, string $search, int $page, int $per_page ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom tables; prepared inline with %i; the filter values are spread.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT o.id, o.variable_symbol, o.first_name, o.last_name, o.email, o.total_amount, o.currency, o.status, o.due_at, o.created_at, e.name AS event_name FROM %i o LEFT JOIN %i e ON e.id = o.event_id WHERE ( %d = 0 OR o.event_id = %d ) AND ( %s = '' OR o.status = %s ) AND ( %s = '' OR o.variable_symbol = %s OR CONCAT(o.first_name, ' ', o.last_name) LIKE %s OR o.email LIKE %s ) ORDER BY o.id DESC LIMIT %d OFFSET %d", $this->table( 'orders' ), $this->table( 'events' ), ...array_merge( $this->filters( $event_id, $status, $search ), array( $per_page, max( 0, $page - 1 ) * $per_page ) ) ) ?? '', ARRAY_A );

		return self::rows( $rows );
	}

	/**
	 * The number of orders matching the filters.
	 *
	 * @param int    $event_id The event, 0 for all.
	 * @param string $status   The status, empty for all.
	 * @param string $search   VS, name or email, may be empty.
	 */
	public function count( int $event_id, string $status, string $search ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; prepared inline with %i; the filter values are spread.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( "SELECT COUNT(*) FROM %i o WHERE ( %d = 0 OR o.event_id = %d ) AND ( %s = '' OR o.status = %s ) AND ( %s = '' OR o.variable_symbol = %s OR CONCAT(o.first_name, ' ', o.last_name) LIKE %s OR o.email LIKE %s )", $this->table( 'orders' ), ...$this->filters( $event_id, $status, $search ) ) ?? '' );
	}

	/**
	 * One order with its event name, or null.
	 *
	 * @param int $id The order.
	 *
	 * @return array<string, string|null>|null
	 */
	public function find( int $id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$row = $this->wpdb->get_row( $this->wpdb->prepare( 'SELECT o.*, e.name AS event_name, e.starts_at AS event_starts_at, e.ends_at AS event_ends_at, e.venue AS event_venue FROM %i o LEFT JOIN %i e ON e.id = o.event_id WHERE o.id = %d', $this->table( 'orders' ), $this->table( 'events' ), $id ) ?? '', ARRAY_A );

		return is_array( $row ) ? array_map( static fn ( mixed $value ): ?string => null === $value ? null : (string) $value, $row ) : null;
	}

	/**
	 * Rows of an order from a child table.
	 *
	 * @param string $what     `items`, `payments`, `history` or `emails`.
	 * @param int    $order_id The order.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function children( string $what, int $order_id ): array {
		[ $table, $columns ] = match ( $what ) {
			'items'    => array( 'order_items', 'id, type_name, seat_key, table_id, whole_table, unit_amount, currency, attendee_name' ),
			'payments' => array( 'payments', 'booked_on, amount_minor, currency, variable_symbol, status, review_reason, note' ),
			'history'  => array( 'order_history', 'from_status, to_status, actor, reason, note, created_at' ),
			default    => array( 'email_queue', 'type, status, attempts, sent_at, created_at' ),
		};
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the column list is a constant above.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT {$columns} FROM %i WHERE order_id = %d ORDER BY id", $this->table( $table ), $order_id ) ?? '', ARRAY_A );

		return self::rows( $rows );
	}

	/**
	 * The events for the filter, newest first.
	 *
	 * @return array<int, string> Name by id.
	 */
	public function events(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline with %i.
		$rows   = self::rows( $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT id, name FROM %i ORDER BY id DESC', $this->table( 'events' ) ) ?? '', ARRAY_A ) );
		$events = array();

		foreach ( $rows as $row ) {
			$events[ (int) $row['id'] ] = (string) $row['name'];
		}

		return $events;
	}

	/**
	 * Orders and their totals by status and currency.
	 *
	 * @param int $event_id The event.
	 *
	 * @return list<array{status: string, currency: string, orders: string, tickets: string, amount: string}>
	 */
	public function status_totals( int $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT o.status, o.currency, COUNT(*) AS orders, SUM((SELECT COUNT(*) FROM %i i WHERE i.order_id = o.id)) AS tickets, SUM(o.total_amount) AS amount FROM %i o WHERE o.event_id = %d GROUP BY o.status, o.currency', $this->table( 'order_items' ), $this->table( 'orders' ), $event_id ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{status: string, currency: string, orders: string, tickets: string, amount: string}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Tickets of orders that are not cancelled, by ticket type: how many and how much is paid.
	 *
	 * @param int $event_id The event.
	 *
	 * @return list<array{type_name: string, currency: string, tickets: string, paid_tickets: string, paid_amount: string}>
	 */
	public function type_totals( int $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT MAX(i.type_name) AS type_name, i.currency, COUNT(*) AS tickets, SUM(o.status = %s) AS paid_tickets, SUM(IF(o.status = %s, i.unit_amount, 0)) AS paid_amount FROM %i i JOIN %i o ON o.id = i.order_id WHERE i.event_id = %d AND o.status <> %s GROUP BY i.ticket_type_id, i.currency ORDER BY type_name', 'paid', 'paid', $this->table( 'order_items' ), $this->table( 'orders' ), $event_id, 'cancelled' ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{type_name: string, currency: string, tickets: string, paid_tickets: string, paid_amount: string}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Orders by the day they were created, in the site's current UTC offset.
	 * Cancelled orders are only counted in `cancelled`; the other figures are of orders still valid.
	 *
	 * @param int $event_id The event.
	 * @param int $offset   The site's UTC offset in seconds.
	 *
	 * @return list<array{day: string, currency: string, orders: string, tickets: string, amount: string, cancelled: string}>
	 */
	public function daily_totals( int $event_id, int $offset ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT DATE(DATE_ADD(o.created_at, INTERVAL %d SECOND)) AS day, o.currency, SUM(o.status <> %s) AS orders, SUM(IF(o.status <> %s, (SELECT COUNT(*) FROM %i i WHERE i.order_id = o.id), 0)) AS tickets, SUM(IF(o.status <> %s, o.total_amount, 0)) AS amount, SUM(o.status = %s) AS cancelled FROM %i o WHERE o.event_id = %d GROUP BY day, o.currency ORDER BY day, o.currency', $offset, 'cancelled', 'cancelled', $this->table( 'order_items' ), 'cancelled', 'cancelled', $this->table( 'orders' ), $event_id ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{day: string, currency: string, orders: string, tickets: string, amount: string, cancelled: string}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Incoming payments linked to the event's orders, by status and currency.
	 *
	 * @param int $event_id The event.
	 *
	 * @return list<array{status: string, currency: string, payments: string, amount: string}>
	 */
	public function payment_totals( int $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT p.status, p.currency, COUNT(*) AS payments, SUM(p.amount_minor) AS amount FROM %i p JOIN %i o ON o.id = p.order_id WHERE o.event_id = %d GROUP BY p.status, p.currency', $this->table( 'payments' ), $this->table( 'orders' ), $event_id ) ?? '', ARRAY_A );

		/**
		 * The rows as selected.
		 *
		 * @var list<array{status: string, currency: string, payments: string, amount: string}>
		 */
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * A batch of the event's orders for export, by ID.
	 *
	 * @param int $event_id The event.
	 * @param int $after    The last exported ID.
	 * @param int $limit    The batch size.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function export_orders( int $event_id, int $after, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		return self::rows( $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT o.id, o.variable_symbol, o.status, o.first_name, o.last_name, o.email, o.phone, o.total_amount, o.currency, o.due_at, o.created_at, (SELECT COUNT(*) FROM %i i WHERE i.order_id = o.id) AS tickets, (SELECT MAX(h.created_at) FROM %i h WHERE h.order_id = o.id AND h.to_status = o.status) AS status_at FROM %i o WHERE o.event_id = %d AND o.id > %d ORDER BY o.id LIMIT %d', $this->table( 'order_items' ), $this->table( 'order_history' ), $this->table( 'orders' ), $event_id, $after, $limit ) ?? '', ARRAY_A ) );
	}

	/**
	 * A batch of the event's tickets for export, by ID.
	 *
	 * @param int $event_id The event.
	 * @param int $after    The last exported ID.
	 * @param int $limit    The batch size.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function export_tickets( int $event_id, int $after, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		return self::rows( $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT i.id, o.variable_symbol, o.status, i.type_name, i.seat_key, i.table_id, i.attendee_name, i.unit_amount, i.currency FROM %i i JOIN %i o ON o.id = i.order_id WHERE i.event_id = %d AND i.id > %d ORDER BY i.id LIMIT %d', $this->table( 'order_items' ), $this->table( 'orders' ), $event_id, $after, $limit ) ?? '', ARRAY_A ) );
	}

	/**
	 * The event's buyers grouped by email, with their orders that are not cancelled.
	 *
	 * @param int $event_id The event.
	 *
	 * @return list<array<string, string|null>>
	 */
	public function customers( int $event_id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared inline with %i.
		return self::rows( $this->wpdb->get_results( $this->wpdb->prepare( 'SELECT MAX(o.first_name) AS first_name, MAX(o.last_name) AS last_name, o.email, MAX(o.phone) AS phone, o.currency, COUNT(*) AS orders, SUM((SELECT COUNT(*) FROM %i i WHERE i.order_id = o.id)) AS tickets, SUM(o.total_amount) AS amount FROM %i o WHERE o.event_id = %d AND o.status <> %s GROUP BY o.email, o.currency ORDER BY MAX(o.last_name), o.email', $this->table( 'order_items' ), $this->table( 'orders' ), $event_id, 'cancelled' ) ?? '', ARRAY_A ) );
	}

	/**
	 * The values of the filter condition, in placeholder order.
	 *
	 * @param int    $event_id The event, 0 for all.
	 * @param string $status   The status, empty for all.
	 * @param string $search   The search text, may be empty.
	 *
	 * @return list<int|string>
	 */
	private function filters( int $event_id, string $status, string $search ): array {
		$like = '%' . $this->wpdb->esc_like( $search ) . '%';

		return array( $event_id, $event_id, $status, $status, $search, $search, $like, $like );
	}

	/**
	 * Result rows with string values.
	 *
	 * @param mixed $rows The result.
	 *
	 * @return list<array<string, string|null>>
	 */
	private static function rows( mixed $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_values(
			array_map(
				static fn ( mixed $row ): array => array_map( static fn ( mixed $value ): ?string => null === $value ? null : (string) $value, (array) $row ),
				$rows
			)
		);
	}

	/**
	 * A table name of the current site.
	 *
	 * @param string $name The unprefixed name.
	 */
	private function table( string $name ): string {
		return ( new Table_Names( $this->wpdb->prefix ) )->get( $name );
	}
}

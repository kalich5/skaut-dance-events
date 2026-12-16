<?php
/**
 * Contains the Export_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Infrastructure\Csv\Csv_Writer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\WordPress\Export_Log;

/**
 * The CSV exports (ADR-0034): orders, tickets and customers of an event, and the filtered payments.
 */
final class Export_Actions {

	public const ACTION = 'skaut_dance_events_export';

	public const EVENT_TYPES = array( 'orders', 'tickets', 'customers', 'checkin' );

	/**
	 * Rows read per query.
	 */
	private const BATCH = 500;

	/**
	 * Constructs the actions.
	 *
	 * @param Event_Repository        $events   The events.
	 * @param Wpdb_Order_Query        $orders   The orders.
	 * @param Wpdb_Payment_Repository $payments The payments.
	 * @param Wpdb_Checkin_Store      $checkins The check-ins.
	 * @param Clock                   $clock    The clock.
	 */
	public function __construct(
		private readonly Event_Repository $events,
		private readonly Wpdb_Order_Query $orders,
		private readonly Wpdb_Payment_Repository $payments,
		private readonly Wpdb_Checkin_Store $checkins,
		private readonly Clock $clock
	) {}

	/**
	 * The nonce action of an export.
	 *
	 * @param string $type     The export type.
	 * @param int    $event_id The event, 0 for payments.
	 */
	public static function nonce_action( string $type, int $event_id ): string {
		return self::ACTION . '_' . $type . '_' . $event_id;
	}

	/**
	 * The URL that downloads an export.
	 *
	 * @param string                $type     The export type.
	 * @param int                   $event_id The event, 0 for payments.
	 * @param array<string, string> $filter   The payment filter.
	 */
	public static function url( string $type, int $event_id, array $filter = array() ): string {
		return wp_nonce_url(
			add_query_arg(
				array_merge(
					$filter,
					array(
						'action' => self::ACTION,
						'type'   => $type,
						'event'  => $event_id,
					)
				),
				admin_url( 'admin-post.php' )
			),
			self::nonce_action( $type, $event_id )
		);
	}

	/**
	 * Streams the requested export (`admin_post_` hook).
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in prepare().
		$job = $this->prepare( wp_unslash( $_GET ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $job['file'] . '"' );
		header( 'Cache-Control: no-store, private' );
		header( 'X-Content-Type-Options: nosniff' );

		$stream = fopen( 'php://output', 'w' );

		if ( false !== $stream ) {
			$this->write( $job, $stream );
		}

		exit;
	}

	/**
	 * Checks the request and names the file; dies when it is not allowed.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return array{type: string, event: int, file: string, filter: array{review: bool, search: string, from: string, to: string}}
	 */
	public function prepare( array $input ): array {
		$type  = is_string( $input['type'] ?? null ) ? sanitize_key( $input['type'] ) : '';
		$event = is_string( $input['event'] ?? null ) ? absint( $input['event'] ) : 0;
		$nonce = is_string( $input['_wpnonce'] ?? null ) ? $input['_wpnonce'] : '';

		if ( ! current_user_can( Capability::Export_Data->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export data.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( $nonce, self::nonce_action( $type, $event ) ) ) {
			wp_die( esc_html__( 'The link has expired. Go back and try again.', 'skaut-dance-events' ), 403 );
		}

		$found = in_array( $type, self::EVENT_TYPES, true ) && $event > 0 ? $this->events->find( new Event_Id( $event ) ) : null;

		if ( 'payments' !== $type && null === $found ) {
			wp_die( esc_html__( 'Nothing to export.', 'skaut-dance-events' ), 404 );
		}

		$name = null === $found ? 'payments' : ltrim( sanitize_title( $found->data->name ) . '-' . $type, '-' );

		return array(
			'type'   => $type,
			'event'  => $event,
			'file'   => $name . '-' . wp_date( 'Y-m-d', $this->clock->now()->getTimestamp() ) . '.csv',
			'filter' => array(
				'review' => 'needs_review' === ( $input['status'] ?? '' ),
				'search' => is_string( $input['s'] ?? null ) ? mb_substr( trim( sanitize_text_field( $input['s'] ) ), 0, 140 ) : '',
				'from'   => self::date( $input['from'] ?? '' ),
				'to'     => self::date( $input['to'] ?? '' ),
			),
		);
	}

	/**
	 * Writes the export and records it.
	 *
	 * @param array{type: string, event: int, file: string, filter: array{review: bool, search: string, from: string, to: string}} $job    The prepared export.
	 * @param resource                                                                                                             $stream Where to write.
	 *
	 * @return int The rows written, without the header.
	 */
	public function write( array $job, $stream ): int {
		$csv  = new Csv_Writer( $stream );
		$rows = match ( $job['type'] ) {
			'orders'    => $this->write_orders( $csv, $job['event'] ),
			'tickets'   => $this->write_tickets( $csv, $job['event'] ),
			'customers' => $this->write_customers( $csv, $job['event'] ),
			'checkin'   => $this->write_checkin( $csv, $job['event'] ),
			default     => $this->write_payments( $csv, $job['filter'] ),
		};

		Export_Log::add( get_current_user_id(), $job['type'], $job['event'], $rows, $this->clock->now() );

		return $rows;
	}

	/**
	 * Writes the orders.
	 *
	 * @param Csv_Writer $csv      The writer.
	 * @param int        $event_id The event.
	 */
	private function write_orders( Csv_Writer $csv, int $event_id ): int {
		$csv->row( array( __( 'Variable symbol', 'skaut-dance-events' ), __( 'Status', 'skaut-dance-events' ), __( 'First name', 'skaut-dance-events' ), __( 'Last name', 'skaut-dance-events' ), __( 'Email', 'skaut-dance-events' ), __( 'Phone', 'skaut-dance-events' ), __( 'Tickets', 'skaut-dance-events' ), __( 'Amount', 'skaut-dance-events' ), __( 'Currency', 'skaut-dance-events' ), __( 'Due', 'skaut-dance-events' ), __( 'Created', 'skaut-dance-events' ), __( 'Paid or cancelled', 'skaut-dance-events' ) ) );
		$count = 0;
		$after = 0;

		do {
			$batch = $this->orders->export_orders( $event_id, $after, self::BATCH );

			foreach ( $batch as $row ) {
				$after = (int) $row['id'];
				++$count;
				$csv->row( array( (string) $row['variable_symbol'], Orders_Screen::status_label( (string) $row['status'] ), (string) $row['first_name'], (string) $row['last_name'], (string) $row['email'], (string) $row['phone'], (int) $row['tickets'], self::money( $row['total_amount'], $row['currency'] ), (string) $row['currency'], self::local( $row['due_at'] ), self::local( $row['created_at'] ), in_array( $row['status'], array( 'paid', 'cancelled' ), true ) ? self::local( $row['status_at'] ) : '' ) );
			}
			$size = count( $batch );
		} while ( self::BATCH === $size );

		return $count;
	}

	/**
	 * Writes the tickets.
	 *
	 * @param Csv_Writer $csv      The writer.
	 * @param int        $event_id The event.
	 */
	private function write_tickets( Csv_Writer $csv, int $event_id ): int {
		$csv->row( array( __( 'Variable symbol', 'skaut-dance-events' ), __( 'Order status', 'skaut-dance-events' ), __( 'Ticket type', 'skaut-dance-events' ), __( 'Seat', 'skaut-dance-events' ), __( 'Table', 'skaut-dance-events' ), __( 'Attendee', 'skaut-dance-events' ), __( 'Price', 'skaut-dance-events' ), __( 'Currency', 'skaut-dance-events' ) ) );
		$count = 0;
		$after = 0;

		do {
			$batch = $this->orders->export_tickets( $event_id, $after, self::BATCH );

			foreach ( $batch as $row ) {
				$after = (int) $row['id'];
				++$count;
				$csv->row( array( (string) $row['variable_symbol'], Orders_Screen::status_label( (string) $row['status'] ), (string) $row['type_name'], $row['seat_key'], $row['table_id'], $row['attendee_name'], self::money( $row['unit_amount'], $row['currency'] ), (string) $row['currency'] ) );
			}
			$size = count( $batch );
		} while ( self::BATCH === $size );

		return $count;
	}

	/**
	 * Writes the customers.
	 *
	 * @param Csv_Writer $csv      The writer.
	 * @param int        $event_id The event.
	 */
	private function write_customers( Csv_Writer $csv, int $event_id ): int {
		$csv->row( array( __( 'First name', 'skaut-dance-events' ), __( 'Last name', 'skaut-dance-events' ), __( 'Email', 'skaut-dance-events' ), __( 'Phone', 'skaut-dance-events' ), __( 'Orders', 'skaut-dance-events' ), __( 'Tickets', 'skaut-dance-events' ), __( 'Amount', 'skaut-dance-events' ), __( 'Currency', 'skaut-dance-events' ) ) );
		$rows = $this->orders->customers( $event_id );

		foreach ( $rows as $row ) {
			$csv->row( array( (string) $row['first_name'], (string) $row['last_name'], (string) $row['email'], (string) $row['phone'], (int) $row['orders'], (int) $row['tickets'], self::money( $row['amount'], $row['currency'] ), (string) $row['currency'] ) );
		}

		return count( $rows );
	}

	/**
	 * Writes the door list with the check-ins.
	 *
	 * @param Csv_Writer $csv      The writer.
	 * @param int        $event_id The event.
	 */
	private function write_checkin( Csv_Writer $csv, int $event_id ): int {
		$csv->row( array( __( 'Attendee', 'skaut-dance-events' ), __( 'Buyer', 'skaut-dance-events' ), __( 'Variable symbol', 'skaut-dance-events' ), __( 'Ticket type', 'skaut-dance-events' ), __( 'Seat', 'skaut-dance-events' ), __( 'Table', 'skaut-dance-events' ), __( 'Order status', 'skaut-dance-events' ), __( 'Checked in', 'skaut-dance-events' ), __( 'Operator', 'skaut-dance-events' ) ) );
		$count = 0;
		$after = 0;

		do {
			$batch = $this->checkins->batch( $event_id, $after, self::BATCH );

			foreach ( $batch as $row ) {
				$after = (int) $row['id'];
				++$count;
				$csv->row( array( $row['attendee_name'], $row['first_name'] . ' ' . $row['last_name'], (string) $row['variable_symbol'], (string) $row['type_name'], $row['seat_key'], $row['table_id'], Orders_Screen::status_label( (string) $row['status'] ), self::local( $row['checked_in_at'] ), $row['operator'] ) );
			}

			$size = count( $batch );
		} while ( self::BATCH === $size );

		return $count;
	}

	/**
	 * Writes the filtered payments.
	 *
	 * @param Csv_Writer                                                    $csv    The writer.
	 * @param array{review: bool, search: string, from: string, to: string} $filter The filter of the Payments screen.
	 */
	private function write_payments( Csv_Writer $csv, array $filter ): int {
		$csv->row( array( __( 'Date', 'skaut-dance-events' ), __( 'Amount', 'skaut-dance-events' ), __( 'Currency', 'skaut-dance-events' ), __( 'Variable symbol', 'skaut-dance-events' ), __( 'Counter-account', 'skaut-dance-events' ), __( 'Message', 'skaut-dance-events' ), __( 'Status', 'skaut-dance-events' ), __( 'Review reason', 'skaut-dance-events' ), __( 'Order', 'skaut-dance-events' ), __( 'Note', 'skaut-dance-events' ) ) );
		$count = 0;
		$page  = 1;

		do {
			$batch = $this->payments->page( $page++, self::BATCH, $filter['review'], $filter['search'], $filter['from'], $filter['to'] );

			foreach ( $batch as $row ) {
				++$count;
				$csv->row( array( $row['booked_on'], self::money( $row['amount_minor'], $row['currency'] ), $row['currency'], $row['variable_symbol'], $row['counter_account'], $row['message'], $row['status'], $row['review_reason'], $row['order_symbol'], $row['note'] ) );
			}
			$size = count( $batch );
		} while ( self::BATCH === $size );

		return $count;
	}

	/**
	 * Money from stored values.
	 *
	 * @param string|null $amount   Minor units.
	 * @param string|null $currency The code.
	 */
	private static function money( ?string $amount, ?string $currency ): Money {
		return new Money( (int) $amount, Currency::from_code( (string) $currency ) );
	}

	/**
	 * A stored UTC time in the site's time zone, or empty.
	 *
	 * @param string|null $utc The stored time.
	 */
	private static function local( ?string $utc ): string {
		return null === $utc || '' === $utc ? '' : ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' );
	}

	/**
	 * A date filter `Y-m-d`, or empty.
	 *
	 * @param mixed $value The value.
	 */
	private static function date( mixed $value ): string {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}
}

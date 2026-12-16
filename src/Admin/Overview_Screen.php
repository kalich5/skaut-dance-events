<?php
/**
 * Contains the Overview_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Application\Payment\Stored_Payment;
use SkautDance\Events\Application\Report\Event_Overview;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\WordPress\Export_Log;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;

/**
 * The overview of one event (ADR-0032): sales, orders by status, revenue and ticket types.
 */
final class Overview_Screen implements Screen {

	public const SLUG = 'skaut-dance-events-overview';

	/**
	 * Constructs the screen.
	 *
	 * @param Event_Repository   $events   The events.
	 * @param Event_Overview     $overview Capacity, holds and sales state.
	 * @param Wpdb_Order_Query   $orders   The order totals.
	 * @param Wpdb_Checkin_Store $checkins The check-in counts.
	 * @param Clock              $clock    The clock.
	 */
	public function __construct(
		private readonly Event_Repository $events,
		private readonly Event_Overview $overview,
		private readonly Wpdb_Order_Query $orders,
		private readonly Wpdb_Checkin_Store $checkins,
		private readonly Clock $clock
	) {}

	/**
	 * The menu slug.
	 */
	public function slug(): string {
		return self::SLUG;
	}

	/**
	 * The title.
	 */
	public function title(): string {
		return __( 'Overview', 'skaut-dance-events' );
	}

	/**
	 * The capability.
	 */
	public function capability(): Capability {
		return Capability::View_Reports;
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		// shortcut: the 100 newest events; a search field when sites keep more.
		$events = array_values( array_filter( $this->events->list( null, 1, 100 ), static fn ( Event $event ): bool => null !== $event->id ) );
		$event  = $this->selected( $events );

		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html( $this->title() ) );

		if ( null === $event || null === $event->id ) {
			printf( '<p>%s</p></div>', esc_html__( 'No events yet.', 'skaut-dance-events' ) );

			return;
		}

		$this->render_select( $events, $event );
		$this->render_cards( $event );
		$this->render_statuses( $event->id->value() );
		$this->render_types( $event->id->value() );
		$this->render_days( $event->id->value() );
		$this->render_reconciliation( $event->id->value() );
		$this->render_exports( $event->id->value() );
		$this->render_privacy( $event );
		echo '</div>';
	}

	/**
	 * The event from the URL, else the nearest one not yet over, else the newest.
	 *
	 * @param list<Event> $events The events.
	 */
	private function selected( array $events ): ?Event {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state.
		return self::pick( $events, isset( $_GET['event'] ) && is_string( $_GET['event'] ) ? absint( $_GET['event'] ) : 0, $this->clock->now() );
	}

	/**
	 * The event with an ID, else the nearest one not yet over, else the newest.
	 *
	 * @param list<Event>       $events The events.
	 * @param int               $id     The requested event, 0 for none.
	 * @param DateTimeImmutable $now    The current time.
	 */
	public static function pick( array $events, int $id, DateTimeImmutable $now ): ?Event {
		foreach ( $events as $event ) {
			if ( $id === $event->id?->value() ) {
				return $event;
			}
		}

		$upcoming = array_filter( $events, static fn ( Event $event ): bool => Event_Status::Archived !== $event->status && $event->data->ends_at >= $now );
		usort( $upcoming, static fn ( Event $a, Event $b ): int => $a->data->starts_at <=> $b->data->starts_at );

		return $upcoming[0] ?? $events[0] ?? null;
	}

	/**
	 * Renders the event select.
	 *
	 * @param list<Event> $events   The events.
	 * @param Event       $selected The shown event.
	 */
	private function render_select( array $events, Event $selected ): void {
		printf( '<form method="get"><input type="hidden" name="page" value="%s"><p><label for="sde-overview-event">%s</label> <select id="sde-overview-event" name="event">', esc_attr( self::SLUG ), esc_html__( 'Event', 'skaut-dance-events' ) );

		foreach ( $events as $event ) {
			printf( '<option value="%d"%s>%s</option>', absint( $event->id?->value() ), selected( $event === $selected, true, false ), esc_html( $event->data->name ) );
		}

		echo '</select> ';
		submit_button( __( 'Show', 'skaut-dance-events' ), 'secondary', '', false );
		echo '</p></form>';
	}

	/**
	 * Renders the key figures.
	 *
	 * @param Event $event The event.
	 */
	private function render_cards( Event $event ): void {
		$live    = $this->overview->of( $event );
		$sold    = 0;
		$revenue = array();
		$average = array();

		foreach ( $this->orders->status_totals( (int) $event->id?->value() ) as $row ) {
			if ( Order_Status::Cancelled->value !== $row['status'] ) {
				$sold += (int) $row['tickets'];
			}

			if ( Order_Status::Paid->value === $row['status'] ) {
				$revenue[] = Money_Formatter::format( new Money( (int) $row['amount'], Currency::from_code( $row['currency'] ) ) );
				$average[] = Money_Formatter::format( new Money( self::average( (int) $row['amount'], (int) $row['orders'] ), Currency::from_code( $row['currency'] ) ) );
			}
		}

		$cards = array(
			__( 'Sold / capacity', 'skaut-dance-events' ) => number_format_i18n( $sold ) . ' / ' . number_format_i18n( $live['capacity'] ),
			__( 'Occupancy', 'skaut-dance-events' )       => 0 === $live['capacity'] ? '–' : number_format_i18n( 100 * $sold / $live['capacity'], 1 ) . ' %',
			__( 'Revenue (paid)', 'skaut-dance-events' )  => array() === $revenue ? Money_Formatter::format( new Money( 0, Currency::czk() ) ) : implode( ', ', $revenue ),
			__( 'Average paid order', 'skaut-dance-events' ) => array() === $average ? '–' : implode( ', ', $average ),
			__( 'Checked in', 'skaut-dance-events' )      => vsprintf( '%s / %s', array_map( 'number_format_i18n', $this->checkins->counts( (int) $event->id?->value() ) ) ),
			__( 'Active reservations', 'skaut-dance-events' ) => number_format_i18n( $live['held'] ),
			__( 'Sales', 'skaut-dance-events' )           => self::sales_label( $live['sales'] ),
		);

		echo '<div class="sde-overview" style="display:flex;flex-wrap:wrap;gap:1em;margin:1em 0">';

		foreach ( $cards as $label => $value ) {
			printf( '<div class="card" style="margin:0;min-width:12em"><h2 class="title">%s</h2><p style="font-size:1.6em;margin:.3em 0">%s</p></div>', esc_html( $label ), esc_html( $value ) );
		}

		echo '</div>';
	}

	/**
	 * Renders the orders by status.
	 *
	 * @param int $event_id The event.
	 */
	private function render_statuses( int $event_id ): void {
		$rows = array();

		foreach ( $this->orders->status_totals( $event_id ) as $row ) {
			$rows[ $row['status'] ][] = $row;
		}

		printf( '<h2>%s</h2><table class="widefat striped" style="max-width:40em"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>', esc_html__( 'Orders', 'skaut-dance-events' ), esc_html__( 'Status', 'skaut-dance-events' ), esc_html__( 'Orders', 'skaut-dance-events' ), esc_html__( 'Tickets', 'skaut-dance-events' ), esc_html__( 'Amount', 'skaut-dance-events' ) );

		foreach ( Order_Status::cases() as $status ) {
			$found = $rows[ $status->value ] ?? array();
			printf(
				'<tr><th scope="row">%s</th><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( Orders_Screen::status_label( $status->value ) ),
				esc_html( number_format_i18n( array_sum( array_map( 'intval', array_column( $found, 'orders' ) ) ) ) ),
				esc_html( number_format_i18n( array_sum( array_map( 'intval', array_column( $found, 'tickets' ) ) ) ) ),
				esc_html( array() === $found ? '–' : implode( ', ', array_map( static fn ( array $row ): string => Money_Formatter::format( new Money( (int) $row['amount'], Currency::from_code( $row['currency'] ) ) ), $found ) ) )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders the tickets by type.
	 *
	 * @param int $event_id The event.
	 */
	private function render_types( int $event_id ): void {
		$rows = $this->orders->type_totals( $event_id );

		printf( '<h2>%s</h2>', esc_html__( 'Tickets by type', 'skaut-dance-events' ) );

		if ( array() === $rows ) {
			printf( '<p>%s</p>', esc_html__( 'No tickets sold yet.', 'skaut-dance-events' ) );

			return;
		}

		printf( '<table class="widefat striped" style="max-width:40em"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>', esc_html__( 'Ticket type', 'skaut-dance-events' ), esc_html__( 'Sold', 'skaut-dance-events' ), esc_html__( 'Paid', 'skaut-dance-events' ), esc_html__( 'Paid amount', 'skaut-dance-events' ) );

		foreach ( $rows as $row ) {
			printf(
				'<tr><th scope="row">%s</th><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $row['type_name'] ),
				esc_html( number_format_i18n( (int) $row['tickets'] ) ),
				esc_html( number_format_i18n( (int) $row['paid_tickets'] ) ),
				esc_html( Money_Formatter::format( new Money( (int) $row['paid_amount'], Currency::from_code( $row['currency'] ) ) ) )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders the sales by day with running totals.
	 *
	 * @param int $event_id The event.
	 */
	private function render_days( int $event_id ): void {
		$rows = $this->orders->daily_totals( $event_id, wp_timezone()->getOffset( $this->clock->now() ) );

		printf( '<h2>%s</h2>', esc_html__( 'Sales by day', 'skaut-dance-events' ) );

		if ( array() === $rows ) {
			printf( '<p>%s</p>', esc_html__( 'No orders yet.', 'skaut-dance-events' ) );

			return;
		}

		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';

		foreach ( array( __( 'Day', 'skaut-dance-events' ), __( 'Orders', 'skaut-dance-events' ), __( 'Tickets', 'skaut-dance-events' ), __( 'Amount', 'skaut-dance-events' ), __( 'Tickets in total', 'skaut-dance-events' ), __( 'Amount in total', 'skaut-dance-events' ), __( 'Cancelled since', 'skaut-dance-events' ) ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}

		echo '</tr></thead><tbody>';
		$tickets = 0;
		$amounts = array();

		foreach ( $rows as $row ) {
			$tickets                    += (int) $row['tickets'];
			$amounts[ $row['currency'] ] = ( $amounts[ $row['currency'] ] ?? 0 ) + (int) $row['amount'];
			$currency                    = Currency::from_code( $row['currency'] );
			printf(
				'<tr><th scope="row">%s</th><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( (string) wp_date( (string) get_option( 'date_format' ), ( new DateTimeImmutable( $row['day'] . ' 12:00', wp_timezone() ) )->getTimestamp() ) ),
				esc_html( number_format_i18n( (int) $row['orders'] ) ),
				esc_html( number_format_i18n( (int) $row['tickets'] ) ),
				esc_html( Money_Formatter::format( new Money( (int) $row['amount'], $currency ) ) ),
				esc_html( number_format_i18n( $tickets ) ),
				esc_html( Money_Formatter::format( new Money( $amounts[ $row['currency'] ], $currency ) ) ),
				esc_html( number_format_i18n( (int) $row['cancelled'] ) )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders the payments of the event's orders and the difference to the paid orders.
	 *
	 * @param int $event_id The event.
	 */
	private function render_reconciliation( int $event_id ): void {
		$paid    = array();
		$matched = array();

		foreach ( $this->orders->status_totals( $event_id ) as $row ) {
			if ( Order_Status::Paid->value === $row['status'] ) {
				$paid[ $row['currency'] ] = (int) $row['amount'];
			}
		}

		printf( '<h2>%s</h2><table class="widefat striped" style="max-width:40em"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>', esc_html__( 'Payment reconciliation', 'skaut-dance-events' ), esc_html__( 'Payments', 'skaut-dance-events' ), esc_html__( 'Count', 'skaut-dance-events' ), esc_html__( 'Amount', 'skaut-dance-events' ) );

		foreach ( $this->orders->payment_totals( $event_id ) as $row ) {
			if ( Stored_Payment::MATCHED === $row['status'] ) {
				$matched[ $row['currency'] ] = (int) $row['amount'];
			}

			printf(
				'<tr><th scope="row">%s</th><td>%s</td><td>%s</td></tr>',
				esc_html( self::payment_label( $row['status'] ) ),
				esc_html( number_format_i18n( (int) $row['payments'] ) ),
				esc_html( Money_Formatter::format( new Money( (int) $row['amount'], Currency::from_code( $row['currency'] ) ) ) )
			);
		}

		foreach ( array_unique( array_merge( array_keys( $paid ), array_keys( $matched ) ) ) as $code ) {
			$currency = Currency::from_code( (string) $code );

			foreach (
				array(
					__( 'Paid orders', 'skaut-dance-events' )      => $paid[ $code ] ?? 0,
					__( 'Matched payments', 'skaut-dance-events' ) => $matched[ $code ] ?? 0,
					__( 'Difference', 'skaut-dance-events' )       => ( $paid[ $code ] ?? 0 ) - ( $matched[ $code ] ?? 0 ),
				) as $label => $amount
			) {
				printf( '<tr><th scope="row">%s</th><td></td><td><strong>%s</strong></td></tr>', esc_html( $label ), esc_html( Money_Formatter::format( new Money( $amount, $currency ) ) ) );
			}
		}

		echo '</tbody></table>';
		printf( '<p class="description">%s</p>', esc_html__( 'A difference comes from orders marked paid without a bank payment, partial payments or overpayments.', 'skaut-dance-events' ) );
	}

	/**
	 * Renders the anonymization of the event and the result of the last run (ADR-0039).
	 *
	 * @param Event $event The event.
	 */
	private function render_privacy( Event $event ): void {
		if ( ! current_user_can( Capability::Manage_Orders->value ) ) {
			return;
		}

		printf( '<h2>%s</h2>', esc_html__( 'Personal data', 'skaut-dance-events' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only result of the last run.
		if ( isset( $_GET['anonymize_error'] ) ) {
			printf( '<div class="notice notice-error inline" role="alert"><p>%s</p></div>', esc_html__( 'The confirmation did not match. Nothing was changed.', 'skaut-dance-events' ) );
		} elseif ( isset( $_GET['anonymized'] ) && is_string( $_GET['anonymized'] ) ) {
			$skipped = isset( $_GET['skipped'] ) && is_string( $_GET['skipped'] ) ? array_filter( explode( ',', sanitize_text_field( wp_unslash( $_GET['skipped'] ) ) ) ) : array();
			/* translators: %d: number of orders */
			$text = sprintf( _n( '%d order anonymized.', '%d orders anonymized.', absint( $_GET['anonymized'] ), 'skaut-dance-events' ), absint( $_GET['anonymized'] ) );

			if ( array() !== $skipped ) {
				/* translators: %s: variable symbols */
				$text .= ' ' . sprintf( __( 'Skipped because a payment waits for review: %s', 'skaut-dance-events' ), implode( ', ', $skipped ) );
			}

			printf( '<div class="notice notice-success inline" role="status"><p>%s</p></div>', esc_html( $text ) );
		}
		// phpcs:enable

		Privacy_Actions::form( 'event', (int) $event->id?->value(), trim( $event->data->name ) );
	}

	/**
	 * Renders the export links and the latest exports, for users who may export.
	 *
	 * @param int $event_id The event.
	 */
	private function render_exports( int $event_id ): void {
		if ( ! current_user_can( Capability::Export_Data->value ) ) {
			return;
		}

		printf( '<h2>%s</h2><p>', esc_html__( 'Exports', 'skaut-dance-events' ) );

		foreach ( self::export_labels() as $type => $label ) {
			if ( 'payments' !== $type ) {
				printf( '<a class="button" href="%s">%s</a> ', esc_url( Export_Actions::url( $type, $event_id ) ), esc_html( $label ) );
			}
		}

		printf( '</p><p class="description">%s</p>', esc_html__( 'CSV for Excel (UTF-8, semicolon). The files contain personal data: keep them safe and delete them when no longer needed.', 'skaut-dance-events' ) );
		$entries = Export_Log::entries();

		if ( array() === $entries ) {
			return;
		}

		printf( '<h3>%s</h3><table class="widefat striped" style="max-width:40em"><tbody>', esc_html__( 'Latest exports', 'skaut-dance-events' ) );

		foreach ( $entries as $entry ) {
			$user = get_userdata( $entry['user'] );
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['at'] ) ),
				esc_html( false === $user ? '–' : $user->display_name ),
				esc_html( self::export_labels()[ $entry['type'] ] ?? $entry['type'] ),
				esc_html( sprintf( /* translators: %d: number of rows */ _n( '%d row', '%d rows', $entry['rows'], 'skaut-dance-events' ), $entry['rows'] ) )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * The names of the exports.
	 *
	 * @return array<string, string>
	 */
	public static function export_labels(): array {
		return array(
			'orders'    => __( 'Orders', 'skaut-dance-events' ),
			'tickets'   => __( 'Tickets', 'skaut-dance-events' ),
			'customers' => __( 'Customers', 'skaut-dance-events' ),
			'checkin'   => __( 'Check-in list', 'skaut-dance-events' ),
			'payments'  => __( 'Payments', 'skaut-dance-events' ),
		);
	}

	/**
	 * Rounds half up the average of an amount over a count.
	 *
	 * @param int $amount The amount in minor units.
	 * @param int $count  The count.
	 */
	public static function average( int $amount, int $count ): int {
		return $count < 1 ? 0 : intdiv( 2 * $amount + $count, 2 * $count );
	}

	/**
	 * The name of a payment status.
	 *
	 * @param string $status The status.
	 */
	private static function payment_label( string $status ): string {
		return match ( $status ) {
			Stored_Payment::MATCHED      => __( 'Matched', 'skaut-dance-events' ),
			Stored_Payment::NEEDS_REVIEW => __( 'Needs review', 'skaut-dance-events' ),
			Stored_Payment::RESOLVED     => __( 'Resolved', 'skaut-dance-events' ),
			default                      => __( 'Unmatched', 'skaut-dance-events' ),
		};
	}

	/**
	 * The name of a sales state.
	 *
	 * @param Sales_State $state The state.
	 */
	private static function sales_label( Sales_State $state ): string {
		return match ( $state ) {
			Sales_State::Open        => __( 'Open', 'skaut-dance-events' ),
			Sales_State::Not_Started => __( 'Not started', 'skaut-dance-events' ),
			Sales_State::Paused      => __( 'Paused', 'skaut-dance-events' ),
			Sales_State::Ended       => __( 'Ended', 'skaut-dance-events' ),
		};
	}
}

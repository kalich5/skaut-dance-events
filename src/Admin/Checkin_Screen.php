<?php
/**
 * Contains the Checkin_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;

/**
 * The door list (ADR-0035): search tickets and check them in, made for a phone, without JavaScript.
 */
final class Checkin_Screen implements Screen {

	public const SLUG = 'skaut-dance-events-checkin';

	/**
	 * The scanner script.
	 */
	public const SCRIPT = 'skaut-dance-events-checkin-scan';

	/**
	 * Constructs the screen.
	 *
	 * @param Event_Repository   $events   The events.
	 * @param Wpdb_Checkin_Store $checkins The tickets and their check-ins.
	 * @param Clock              $clock    The clock.
	 */
	public function __construct(
		private readonly Event_Repository $events,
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
		return __( 'Check-in', 'skaut-dance-events' );
	}

	/**
	 * The capability.
	 */
	public function capability(): Capability {
		return Capability::Manage_Checkin;
	}

	/**
	 * The URL of the screen.
	 *
	 * @param array<string, string|int> $args The query arguments.
	 */
	public static function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), array_filter( $args, static fn ( string|int $value ): bool => '' !== $value && 0 !== $value ) ), admin_url( 'admin.php' ) );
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
		$event  = Overview_Screen::pick( $events, absint( $this->query( 'event' ) ), $this->clock->now() );
		$search = mb_substr( trim( $this->query( 's' ) ), 0, 100 );

		echo '<div class="wrap sde-checkin"><style>.sde-checkin input[type=search],.sde-checkin select{min-height:44px;font-size:16px;max-width:100%}.sde-checkin .button{min-height:44px;line-height:42px;padding:0 1.2em;font-size:16px}.sde-checkin__ticket{border:1px solid #c3c4c7;background:#fff;padding:.8em;margin:.6em 0;max-width:40em}.sde-checkin__ticket--done{border-left:6px solid #00a32a}.sde-checkin__ticket--blocked{border-left:6px solid #d63638}.sde-scan__code{min-height:44px;font-size:16px;width:20em;max-width:100%}.sde-scan__video{display:block;width:100%;max-width:28em;margin:.6em 0;background:#000}.sde-scan__result{padding:1em;margin:.6em 0;max-width:40em;font-size:18px}.sde-scan__result strong{display:block;font-size:28px}.sde-scan__result--ok{background:#00a32a;color:#fff}.sde-scan__result--warn{background:#dba617;color:#1d2327}.sde-scan__result--error{background:#d63638;color:#fff}.sde-scan__tickets{list-style:none;margin:.6em 0}.sde-scan__tickets li{margin:.4em 0}.sde-scan__tickets input{width:24px;height:24px}.sde-scan__confirm{min-height:44px;font-size:16px}</style>';
		printf( '<h1>%s</h1>', esc_html( $this->title() ) );

		if ( null === $event || null === $event->id ) {
			printf( '<p>%s</p></div>', esc_html__( 'No events yet.', 'skaut-dance-events' ) );

			return;
		}

		$this->render_notice();
		$this->render_scan( $event->id->value() );
		$this->render_form( $events, $event, $search );

		$counts = $this->checkins->counts( $event->id->value() );
		/* translators: 1: checked-in tickets, 2: tickets of paid orders */
		printf( '<p><strong>%s</strong></p>', esc_html( sprintf( __( 'Checked in %1$s of %2$s paid tickets', 'skaut-dance-events' ), number_format_i18n( $counts['checked_in'] ), number_format_i18n( $counts['paid'] ) ) ) );

		if ( mb_strlen( $search ) >= 2 ) {
			$this->render_tickets( $event->id->value(), $search );
		}

		echo '</div>';
	}

	/**
	 * Renders the result of the last button.
	 */
	private function render_notice(): void {
		$message = match ( $this->query( 'message' ) ) {
			'checked_in' => __( 'Checked in.', 'skaut-dance-events' ),
			'undone'     => __( 'Check-in undone.', 'skaut-dance-events' ),
			default      => '',
		};
		$error = match ( $this->query( 'error' ) ) {
			''               => '',
			'duplicate'      => __( 'This ticket is already checked in. See below when and by whom.', 'skaut-dance-events' ),
			'unpaid'         => __( 'The order is not paid: the ticket cannot be checked in. An order manager can mark it paid first.', 'skaut-dance-events' ),
			'not_checked_in' => __( 'The ticket is not checked in.', 'skaut-dance-events' ),
			default          => __( 'The ticket was not found for this event.', 'skaut-dance-events' ),
		};

		if ( '' !== $message ) {
			printf( '<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html( $message ) );
		}

		if ( '' !== $error ) {
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $error ) );
		}
	}

	/**
	 * Renders the scanner (ADR-0046). Hidden until its script runs; the search below works without it.
	 *
	 * @param int $event_id The event at this door.
	 */
	private function render_scan( int $event_id ): void {
		$plugin = defined( 'SKAUT_DANCE_EVENTS_FILE' ) ? (string) constant( 'SKAUT_DANCE_EVENTS_FILE' ) : '';
		$asset  = '' === $plugin ? '' : dirname( $plugin ) . '/build/checkin-scan.asset.php';

		if ( '' === $asset || ! is_readable( $asset ) ) {
			return;
		}

		$data = require $asset;
		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'build/checkin-scan.js', $plugin ),
			is_array( $data ) && is_array( $data['dependencies'] ?? null ) ? array_values( array_filter( $data['dependencies'], static fn( mixed $dependency ): bool => is_string( $dependency ) && '' !== $dependency ) ) : array(),
			is_array( $data ) && is_string( $data['version'] ?? null ) ? $data['version'] : null,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::SCRIPT, 'skaut-dance-events', dirname( $plugin ) . '/languages' );

		printf(
			'<section class="sde-scan" hidden data-api="%1$s" data-nonce="%2$s" data-event="%3$d" aria-labelledby="sde-scan-title"><h2 id="sde-scan-title">%4$s</h2><form class="sde-scan__form"><label for="sde-scan-code">%5$s</label><br><input type="text" id="sde-scan-code" class="sde-scan__code" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="go"> <button type="submit" class="button">%6$s</button> <button type="button" class="button button-primary sde-scan__camera">%7$s</button></form><video class="sde-scan__video" playsinline muted hidden></video><div class="sde-scan__result" role="status" aria-live="assertive"></div></section>',
			esc_url( rest_url( Rest_Api::NAMESPACE ) ),
			esc_attr( wp_create_nonce( 'wp_rest' ) ),
			absint( $event_id ),
			esc_html__( 'Scan tickets', 'skaut-dance-events' ),
			esc_html__( 'Ticket code (camera or barcode reader)', 'skaut-dance-events' ),
			esc_html__( 'Check', 'skaut-dance-events' ),
			esc_html__( 'Scan with camera', 'skaut-dance-events' )
		);
	}

	/**
	 * Renders the event select and the search field.
	 *
	 * @param list<Event> $events   The events.
	 * @param Event       $selected The shown event.
	 * @param string      $search   The search text.
	 */
	private function render_form( array $events, Event $selected, string $search ): void {
		printf( '<form method="get" role="search"><input type="hidden" name="page" value="%s"><p><label for="sde-checkin-event">%s</label><br><select id="sde-checkin-event" name="event">', esc_attr( self::SLUG ), esc_html__( 'Event', 'skaut-dance-events' ) );

		foreach ( $events as $event ) {
			printf( '<option value="%d"%s>%s</option>', absint( $event->id?->value() ), selected( $event === $selected, true, false ), esc_html( $event->data->name ) );
		}

		printf(
			'</select></p><p><label for="sde-checkin-search">%1$s</label><br><input type="search" id="sde-checkin-search" name="s" value="%2$s" minlength="2" autocomplete="off" autofocus> <button type="submit" class="button button-primary">%3$s</button></p></form>',
			esc_html__( 'Name, variable symbol, seat or table', 'skaut-dance-events' ),
			esc_attr( $search ),
			esc_html__( 'Search', 'skaut-dance-events' )
		);
	}

	/**
	 * Renders the matching tickets with their buttons.
	 *
	 * @param int    $event_id The event.
	 * @param string $search   The search text.
	 */
	private function render_tickets( int $event_id, string $search ): void {
		$tickets = $this->checkins->search( $event_id, $search );

		if ( array() === $tickets ) {
			printf( '<p>%s</p>', esc_html__( 'No tickets found.', 'skaut-dance-events' ) );

			return;
		}

		foreach ( $tickets as $ticket ) {
			$done = null !== $ticket['checked_in_at'];
			$paid = Order_Status::Paid->value === $ticket['status'];

			printf(
				'<div class="sde-checkin__ticket%1$s"><p><strong>%2$s</strong><br>%3$s</p><p>%4$s</p>',
				$done ? ' sde-checkin__ticket--done' : ( $paid ? '' : ' sde-checkin__ticket--blocked' ),
				esc_html( self::holder( $ticket ) ),
				esc_html( implode( ' · ', array_filter( array( (string) $ticket['type_name'], (string) ( $ticket['seat_key'] ?? $ticket['table_id'] ?? '' ), 'VS ' . $ticket['variable_symbol'], $ticket['first_name'] . ' ' . $ticket['last_name'] ) ) ) ),
				esc_html( self::state( $ticket ) )
			);

			if ( $done || $paid ) {
				$this->render_button( $event_id, $search, (int) $ticket['id'], $done, self::holder( $ticket ) );
			}

			echo '</div>';
		}

		if ( Wpdb_Checkin_Store::SEARCH_LIMIT === count( $tickets ) ) {
			printf( '<p>%s</p>', esc_html__( 'Showing the first 50 tickets. Refine the search.', 'skaut-dance-events' ) );
		}
	}

	/**
	 * Who a ticket is for: the attendee, else the buyer.
	 *
	 * @param array<string, string|null> $ticket The ticket row.
	 */
	public static function holder( array $ticket ): string {
		return '' !== (string) $ticket['attendee_name'] ? (string) $ticket['attendee_name'] : $ticket['first_name'] . ' ' . $ticket['last_name'];
	}

	/**
	 * The state of a ticket for people.
	 *
	 * @param array<string, string|null> $ticket The ticket row.
	 */
	public static function state( array $ticket ): string {
		if ( null !== $ticket['checked_in_at'] ) {
			$at = ( new DateTimeImmutable( $ticket['checked_in_at'], new DateTimeZone( 'UTC' ) ) )->getTimestamp();

			/* translators: 1: time, 2: user name */
			return sprintf( __( 'Checked in at %1$s by %2$s', 'skaut-dance-events' ), (string) wp_date( (string) get_option( 'time_format' ), $at ), $ticket['operator'] ?? '–' );
		}

		return Order_Status::Paid->value === $ticket['status'] ? __( 'Paid, not checked in', 'skaut-dance-events' ) : sprintf( /* translators: %s: order status */ __( 'Cannot be checked in: %s', 'skaut-dance-events' ), Orders_Screen::status_label( (string) $ticket['status'] ) );
	}

	/**
	 * Renders the check-in or undo button of a ticket.
	 *
	 * @param int    $event_id The event.
	 * @param string $search   The search to return to.
	 * @param int    $item_id  The ticket.
	 * @param bool   $done     Whether it is checked in.
	 * @param string $name     Who the ticket is for, in the button's accessible name.
	 */
	private function render_button( int $event_id, string $search, int $item_id, bool $done, string $name ): void {
		$operation = $done ? Checkin_Service::UNDO : Checkin_Service::CHECK_IN;

		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="operation" value="%s"><input type="hidden" name="ticket" value="%d"><input type="hidden" name="event" value="%d"><input type="hidden" name="s" value="%s">', esc_attr( Checkin_Actions::ACTION ), esc_attr( $operation ), absint( $item_id ), absint( $event_id ), esc_attr( $search ) );
		wp_nonce_field( Checkin_Actions::nonce_action( $operation, $item_id ), '_wpnonce', false );
		$text = $done ? __( 'Undo check-in', 'skaut-dance-events' ) : __( 'Check in', 'skaut-dance-events' );
		printf( '<button type="submit" class="button %s" aria-label="%s">%s</button></form>', $done ? 'button-secondary' : 'button-primary', esc_attr( $text . ': ' . $name ), esc_html( $text ) );
	}

	/**
	 * A sanitized query parameter.
	 *
	 * @param string $name The parameter.
	 */
	private function query( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; changes go through Checkin_Actions with nonces.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}
}

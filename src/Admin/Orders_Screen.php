<?php
/**
 * Contains the Orders_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use DateTimeZone;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;

/**
 * The Orders screen: filtered list and an order detail with its actions (ADR-0030).
 */
final class Orders_Screen implements Screen {

	public const SLUG = 'skaut-dance-events-orders';

	private const PER_PAGE = 30;

	/**
	 * Constructs the screen.
	 *
	 * @param Wpdb_Order_Query $orders The order views of the current site.
	 */
	public function __construct( private readonly Wpdb_Order_Query $orders ) {}

	/**
	 * The page slug.
	 *
	 * @return non-falsy-string
	 */
	public function slug(): string {
		return self::SLUG;
	}

	/**
	 * The translated title.
	 */
	public function title(): string {
		return __( 'Orders', 'skaut-dance-events' );
	}

	/**
	 * The capability required to open the screen.
	 */
	public function capability(): Capability {
		return Capability::Manage_Orders;
	}

	/**
	 * A URL of this screen.
	 *
	 * @param array<string, string|int> $args Query arguments.
	 */
	public static function url( array $args ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The translated name of an order status.
	 *
	 * @param string $status The status.
	 */
	public static function status_label( string $status ): string {
		return match ( Order_Status::tryFrom( $status ) ) {
			Order_Status::Pending_Payment => __( 'Pending payment', 'skaut-dance-events' ),
			Order_Status::Overdue         => __( 'Overdue', 'skaut-dance-events' ),
			Order_Status::Paid            => __( 'Paid', 'skaut-dance-events' ),
			Order_Status::Cancelled       => __( 'Cancelled', 'skaut-dance-events' ),
			default                       => $status,
		};
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		echo '<div class="wrap">';
		$order = absint( $this->query( 'order' ) );
		$row   = $order > 0 ? $this->orders->find( $order ) : null;

		if ( null !== $row ) {
			$this->render_detail( $row );
		} else {
			$this->render_list( $order > 0 ? 'not_found' : $this->query( 'error' ) );
		}

		echo '</div>';
	}

	/**
	 * Renders the filters and the list.
	 *
	 * @param string $error An error code, or empty.
	 */
	private function render_list( string $error ): void {
		$event  = absint( $this->query( 'event' ) );
		$status = null === Order_Status::tryFrom( $this->query( 'status' ) ) ? '' : $this->query( 'status' );
		$search = $this->query( 's', false );
		$page   = max( 1, absint( $this->query( 'paged' ) ) );
		$total  = $this->orders->count( $event, $status, $search );

		printf( '<h1>%s</h1>', esc_html( $this->title() ) );

		if ( '' !== $error ) {
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html__( 'The order does not exist.', 'skaut-dance-events' ) );
		}

		$this->render_filters( $event, $status, $search );
		echo '<table class="widefat striped"><thead><tr>';

		foreach ( array( __( 'Variable symbol', 'skaut-dance-events' ), __( 'Buyer', 'skaut-dance-events' ), __( 'Event', 'skaut-dance-events' ), __( 'Total', 'skaut-dance-events' ), __( 'Status', 'skaut-dance-events' ), __( 'Due', 'skaut-dance-events' ), __( 'Created', 'skaut-dance-events' ) ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}

		echo '</tr></thead><tbody>';

		foreach ( $this->orders->list( $event, $status, $search, $page, self::PER_PAGE ) as $row ) {
			printf(
				'<tr><td><a href="%1$s"><strong>%2$s</strong></a></td><td>%3$s<br>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td><td>%8$s</td><td>%9$s</td></tr>',
				esc_url( self::url( array( 'order' => (int) $row['id'] ) ) ),
				esc_html( (string) $row['variable_symbol'] ),
				esc_html( $row['first_name'] . ' ' . $row['last_name'] ),
				esc_html( (string) $row['email'] ),
				esc_html( (string) $row['event_name'] ),
				esc_html( self::money( $row['total_amount'], $row['currency'] ) ),
				esc_html( self::status_label( (string) $row['status'] ) ),
				esc_html( self::time( $row['due_at'] ) ),
				esc_html( self::time( $row['created_at'] ) )
			);
		}

		if ( 0 === $total ) {
			printf( '<tr><td colspan="7">%s</td></tr>', esc_html__( 'No orders found.', 'skaut-dance-events' ) );
		}

		echo '</tbody></table>';
		$links = paginate_links(
			array(
				'base'    => add_query_arg(
					'paged',
					'%#%',
					self::url(
						array_filter(
							array(
								'event'  => $event,
								'status' => $status,
								's'      => $search,
							)
						)
					)
				),
				'format'  => '',
				'current' => $page,
				'total'   => (int) ceil( $total / self::PER_PAGE ),
			)
		);

		if ( is_string( $links ) ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
		}
	}

	/**
	 * Renders the filter form.
	 *
	 * @param int    $event  The selected event.
	 * @param string $status The selected status.
	 * @param string $search The search text.
	 */
	private function render_filters( int $event, string $status, string $search ): void {
		printf( '<form method="get" class="search-form" style="margin:1em 0"><input type="hidden" name="page" value="%s">', esc_attr( self::SLUG ) );
		printf( '<label class="screen-reader-text" for="sde-order-event">%s</label><select id="sde-order-event" name="event"><option value="0">%s</option>', esc_html__( 'Event', 'skaut-dance-events' ), esc_html__( 'All events', 'skaut-dance-events' ) );

		foreach ( $this->orders->events() as $id => $name ) {
			printf( '<option value="%d"%s>%s</option>', absint( $id ), selected( $id, $event, false ), esc_html( $name ) );
		}

		printf( '</select> <label class="screen-reader-text" for="sde-order-status">%s</label><select id="sde-order-status" name="status"><option value="">%s</option>', esc_html__( 'Status', 'skaut-dance-events' ), esc_html__( 'All statuses', 'skaut-dance-events' ) );

		foreach ( Order_Status::cases() as $case ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $case->value ), selected( $case->value, $status, false ), esc_html( self::status_label( $case->value ) ) );
		}

		printf(
			'</select> <label class="screen-reader-text" for="sde-order-search">%1$s</label><input type="search" id="sde-order-search" name="s" value="%2$s" placeholder="%1$s"> ',
			esc_attr__( 'Variable symbol, name or email', 'skaut-dance-events' ),
			esc_attr( $search )
		);
		submit_button( __( 'Filter', 'skaut-dance-events' ), 'secondary', '', false );
		echo '</form>';
	}

	/**
	 * Renders an order with its items, payments, history, emails and actions.
	 *
	 * @param array<string, string|null> $order The order row.
	 */
	private function render_detail( array $order ): void {
		$id = (int) $order['id'];

		printf( '<h1>%s</h1>', esc_html( sprintf( /* translators: %s: variable symbol */ __( 'Order %s', 'skaut-dance-events' ), (string) $order['variable_symbol'] ) ) );
		printf( '<p><a href="%s">%s</a></p>', esc_url( self::url( array() ) ), esc_html__( '← All orders', 'skaut-dance-events' ) );
		$this->render_notice();
		echo '<table class="widefat striped" style="max-width:40em"><tbody>';

		foreach (
			array(
				__( 'Event', 'skaut-dance-events' )  => (string) $order['event_name'],
				__( 'Status', 'skaut-dance-events' ) => self::status_label( (string) $order['status'] ),
				__( 'Total', 'skaut-dance-events' )  => self::money( $order['total_amount'], $order['currency'] ),
				__( 'Due', 'skaut-dance-events' )    => self::time( $order['due_at'] ),
				__( 'Buyer', 'skaut-dance-events' )  => null === ( $order['anonymized_at'] ?? null ) ? $order['first_name'] . ' ' . $order['last_name'] . ', ' . $order['email'] . ', ' . $order['phone'] : sprintf( /* translators: %s: date and time */ __( 'Anonymized on %s', 'skaut-dance-events' ), self::time( $order['anonymized_at'] ) ),
			) as $label => $value
		) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $value ) );
		}

		echo '</tbody></table>';
		$this->render_children( $id );
		$this->render_actions( $order );
	}

	/**
	 * Renders the payments, history and emails of an order.
	 *
	 * @param int $id The order.
	 */
	private function render_children( int $id ): void {
		$sections = array(
			'payments' => array( __( 'Payments', 'skaut-dance-events' ), array( 'booked_on', 'amount_minor', 'variable_symbol', 'status', 'review_reason', 'note' ) ),
			'history'  => array( __( 'History', 'skaut-dance-events' ), array( 'created_at', 'from_status', 'to_status', 'reason', 'actor', 'note' ) ),
			'emails'   => array( __( 'Emails', 'skaut-dance-events' ), array( 'type', 'status', 'attempts', 'sent_at' ) ),
		);

		foreach ( $sections as $what => [ $heading, $columns ] ) {
			$rows = $this->orders->children( $what, $id );
			printf( '<h2>%s</h2>', esc_html( $heading ) );

			if ( array() === $rows ) {
				printf( '<p>%s</p>', esc_html__( 'None.', 'skaut-dance-events' ) );
				continue;
			}

			echo '<table class="widefat striped"><tbody>';

			foreach ( $rows as $row ) {
				echo '<tr>';

				foreach ( $columns as $column ) {
					printf( '<td>%s</td>', esc_html( self::cell( $column, $row ) ) );
				}

				echo '</tr>';
			}

			echo '</tbody></table>';
		}
	}

	/**
	 * Renders the action forms the order's status allows.
	 *
	 * @param array<string, string|null> $order The order row.
	 */
	private function render_actions( array $order ): void {
		$id     = (int) $order['id'];
		$status = Order_Status::tryFrom( (string) $order['status'] );
		$unpaid = Order_Status::Pending_Payment === $status || Order_Status::Overdue === $status;

		printf( '<h2>%s</h2>', esc_html__( 'Actions', 'skaut-dance-events' ) );

		if ( null !== ( $order['anonymized_at'] ?? null ) ) {
			printf( '<p>%s</p>', esc_html__( 'The personal data of this order were removed; it can no longer be changed.', 'skaut-dance-events' ) );

			return;
		}

		if ( $unpaid ) {
			$due = ( new DateTimeImmutable( (string) $order['due_at'], new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->modify( '+3 days' );
			$this->form( $order, 'extend', __( 'Extend deadline', 'skaut-dance-events' ), sprintf( '<label>%s <input type="datetime-local" name="due_at" value="%s" required></label>', esc_html__( 'New deadline', 'skaut-dance-events' ), esc_attr( $due->format( 'Y-m-d\TH:i' ) ) ) );
			$this->form( $order, 'pay', __( 'Mark paid', 'skaut-dance-events' ), $this->note_field( $id, 'pay', true ) );
			$this->form( $order, 'resend', __( 'Resend order email', 'skaut-dance-events' ), '' );
		}

		if ( Order_Status::Cancelled !== $status ) {
			$this->form( $order, 'cancel', __( 'Cancel order', 'skaut-dance-events' ), $this->note_field( $id, 'cancel', false ) . '<p class="description">' . esc_html__( 'Releases the seats and emails the buyer. Refunds are handled outside the plugin.', 'skaut-dance-events' ) . '</p>' );
		}

		$this->form( $order, 'details', __( 'Save contact and attendees', 'skaut-dance-events' ), $this->details_fields( $order ) );
		printf( '<h2>%s</h2>', esc_html__( 'Personal data', 'skaut-dance-events' ) );
		Privacy_Actions::form( 'order', $id, (string) $order['variable_symbol'] );
	}

	/**
	 * The contact and attendee fields.
	 *
	 * @param array<string, string|null> $order The order row.
	 */
	private function details_fields( array $order ): string {
		$html = '<table class="form-table" role="presentation"><tbody>';

		foreach ( array(
			'first_name' => __( 'First name', 'skaut-dance-events' ),
			'last_name'  => __( 'Last name', 'skaut-dance-events' ),
			'email'      => __( 'Email', 'skaut-dance-events' ),
			'phone'      => __( 'Phone', 'skaut-dance-events' ),
		) as $field => $label ) {
			$html .= sprintf( '<tr><th scope="row"><label for="sde-order-%1$s">%2$s</label></th><td><input type="%3$s" class="regular-text" id="sde-order-%1$s" name="%1$s" value="%4$s" required></td></tr>', esc_attr( $field ), esc_html( $label ), 'email' === $field ? 'email' : 'text', esc_attr( (string) $order[ $field ] ) );
		}

		foreach ( $this->orders->children( 'items', (int) $order['id'] ) as $item ) {
			$place = null !== $item['seat_key'] ? (string) $item['seat_key'] : (string) $item['table_id'];
			$html .= sprintf(
				'<tr><th scope="row"><label for="sde-attendee-%1$d">%2$s</label></th><td><input type="text" class="regular-text" id="sde-attendee-%1$d" name="attendees[%1$d]" value="%3$s" maxlength="100" placeholder="%4$s"></td></tr>',
				absint( $item['id'] ),
				esc_html( $item['type_name'] . ( '' === $place ? '' : ' – ' . $place ) . ', ' . self::money( $item['unit_amount'], $item['currency'] ) ),
				esc_attr( (string) $item['attendee_name'] ),
				esc_attr__( 'Attendee name (optional)', 'skaut-dance-events' )
			);
		}

		return $html . '</tbody></table>';
	}

	/**
	 * A note field.
	 *
	 * @param int    $id        The order.
	 * @param string $operation The operation.
	 * @param bool   $required  Whether it is required.
	 */
	private function note_field( int $id, string $operation, bool $required ): string {
		return sprintf(
			'<label for="sde-note-%1$s-%2$d">%3$s</label><br><textarea id="sde-note-%1$s-%2$d" name="note" rows="2" cols="50" maxlength="500"%4$s></textarea>',
			esc_attr( $operation ),
			$id,
			esc_html( $required ? __( 'Note (required, e.g. paid in cash)', 'skaut-dance-events' ) : __( 'Note (optional)', 'skaut-dance-events' ) ),
			$required ? ' required' : ''
		);
	}

	/**
	 * Renders one action form.
	 *
	 * @param array<string, string|null> $order     The order row.
	 * @param string                     $operation The operation.
	 * @param string                     $label     The button.
	 * @param string                     $fields    Escaped field HTML.
	 */
	private function form( array $order, string $operation, string $label, string $fields ): void {
		printf( '<form method="post" action="%s" style="margin:0 0 1.5em">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf(
			'<input type="hidden" name="action" value="%s"><input type="hidden" name="operation" value="%s"><input type="hidden" name="order" value="%d"><input type="hidden" name="version" value="%d">',
			esc_attr( Order_Actions::ACTION ),
			esc_attr( $operation ),
			absint( $order['id'] ),
			absint( $order['version'] )
		);
		wp_nonce_field( Order_Actions::nonce_action( $operation, (int) $order['id'] ) );
		echo $fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in this class.
		submit_button( $label, 'cancel' === $operation ? 'delete' : 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Renders the message or error from the URL.
	 */
	private function render_notice(): void {
		$error = $this->query( 'error' );

		if ( '' !== $error ) {
			$text = match ( $error ) {
				'conflict' => __( 'The order was changed meanwhile. Reload and try again.', 'skaut-dance-events' ),
				'state'    => __( 'This action is not possible in the order\'s current state.', 'skaut-dance-events' ),
				'required' => __( 'A required field is empty.', 'skaut-dance-events' ),
				'too_long' => __( 'A field is too long.', 'skaut-dance-events' ),
				'confirm'    => __( 'The confirmation did not match. Nothing was changed.', 'skaut-dance-events' ),
				'unresolved' => __( 'A payment of this order waits for review. Resolve it first, then anonymize.', 'skaut-dance-events' ),
				default    => __( 'A field has an invalid value.', 'skaut-dance-events' ),
			};
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $text ) );

			return;
		}

		$text = match ( $this->query( 'message' ) ) {
			'cancel'  => __( 'Order cancelled.', 'skaut-dance-events' ),
			'extend'  => __( 'Deadline extended.', 'skaut-dance-events' ),
			'pay'     => __( 'Order marked paid.', 'skaut-dance-events' ),
			'details' => __( 'Contact and attendees saved.', 'skaut-dance-events' ),
			'resend'  => __( 'The order email will be sent again.', 'skaut-dance-events' ),
			'anonymized' => __( 'The personal data of the order were removed.', 'skaut-dance-events' ),
			default   => '',
		};

		if ( '' !== $text ) {
			printf( '<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html( $text ) );
		}
	}

	/**
	 * A cell of a child table.
	 *
	 * @param string                     $column The column.
	 * @param array<string, string|null> $row    The row.
	 */
	private static function cell( string $column, array $row ): string {
		$value = $row[ $column ] ?? null;

		return match ( $column ) {
			'amount_minor'             => self::money( $value, $row['currency'] ?? 'CZK' ),
			'created_at', 'sent_at'    => self::time( $value ),
			'from_status', 'to_status' => null === $value ? '' : self::status_label( $value ),
			'actor'                    => null === $value ? __( 'System', 'skaut-dance-events' ) : (string) ( get_userdata( (int) $value )->display_name ?? '#' . $value ),
			default                    => (string) $value,
		};
	}

	/**
	 * A formatted amount.
	 *
	 * @param string|null $minor    Minor units.
	 * @param string|null $currency The currency.
	 */
	private static function money( ?string $minor, ?string $currency ): string {
		return Money_Formatter::format( new Money( (int) $minor, Currency::from_code( (string) $currency ) ) );
	}

	/**
	 * A UTC database time in the site's format.
	 *
	 * @param string|null $time The time.
	 */
	private static function time( ?string $time ): string {
		return null === $time ? '' : Events_Screen::format_time( new DateTimeImmutable( $time, new DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * A query argument.
	 *
	 * @param string $name The argument.
	 * @param bool   $key  Whether to sanitize it as a key.
	 */
	private function query( string $name, bool $key = true ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; changes go through Order_Actions with nonces.
		$value = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';

		return $key ? sanitize_key( $value ) : $value;
	}
}

<?php
/**
 * Contains the Events_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;

/**
 * The Events screen: list, add/edit form, status change and delete confirmation.
 */
final class Events_Screen implements Screen {

	public const SLUG = 'skaut-dance-events';

	private const INPUT_TIME_FORMAT = 'Y-m-d\TH:i';

	/**
	 * Constructs the screen.
	 *
	 * @param Event_Repository $events The events of the current site.
	 */
	public function __construct( private readonly Event_Repository $events ) {}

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
		return __( 'Events', 'skaut-dance-events' );
	}

	/**
	 * The capability required to open the screen.
	 */
	public function capability(): Capability {
		return Capability::Manage_Events;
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
	 * The translated label of a status.
	 *
	 * @param Event_Status $status The status.
	 */
	public static function status_label( Event_Status $status ): string {
		return match ( $status ) {
			Event_Status::Draft        => __( 'Draft', 'skaut-dance-events' ),
			Event_Status::Preparing    => __( 'Preparing', 'skaut-dance-events' ),
			Event_Status::Sales_Open   => __( 'Sales open', 'skaut-dance-events' ),
			Event_Status::Sales_Paused => __( 'Sales paused', 'skaut-dance-events' ),
			Event_Status::Closed       => __( 'Closed', 'skaut-dance-events' ),
			Event_Status::Archived     => __( 'Archived', 'skaut-dance-events' ),
		};
	}

	/**
	 * A time for display, in the site timezone and format.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	public static function format_time( DateTimeImmutable $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time->getTimestamp() );
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		echo '<div class="wrap">';
		$action = $this->query( 'action' );

		if ( 'new' === $action ) {
			$this->render_form( null );
		} elseif ( 'edit' === $action || 'delete' === $action ) {
			$event = $this->requested_event();

			if ( null === $event ) {
				$this->render_list( 'not_found' );
			} elseif ( 'delete' === $action ) {
				$this->render_delete( $event );
			} else {
				$this->render_form( $event );
			}
		} else {
			$this->render_list( null );
		}

		echo '</div>';
	}

	/**
	 * Renders the list.
	 *
	 * @param string|null $error An error code to show instead of the one in the URL.
	 */
	private function render_list( ?string $error ): void {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		printf(
			'<h1 class="wp-heading-inline">%s</h1> <a href="%s" class="page-title-action">%s</a><hr class="wp-header-end">',
			esc_html( $this->title() ),
			esc_url( self::url( array( 'action' => 'new' ) ) ),
			esc_html__( 'Add New Event', 'skaut-dance-events' )
		);
		$this->render_notice( $error );

		$table = new Event_List_Table( $this->events );
		$table->prepare_items();
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		$table->display();
		echo '</form>';
	}

	/**
	 * Renders the add/edit form and, for a stored event, the status change.
	 *
	 * @param Event|null $event The event, or null for a new one.
	 */
	private function render_form( ?Event $event ): void {
		$id     = null === $event || null === $event->id ? 0 : $event->id->value();
		$values = $this->form_values( $event );

		printf( '<h1>%s</h1>', esc_html( null === $event ? __( 'Add New Event', 'skaut-dance-events' ) : __( 'Edit Event', 'skaut-dance-events' ) ) );
		$this->render_notice( null );

		printf( '<form method="post" action="%s" novalidate>', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Event_Actions::SAVE ) );
		printf( '<input type="hidden" name="event" value="%d">', absint( $id ) );
		printf( '<input type="hidden" name="version" value="%d">', null === $event ? 0 : absint( $event->version ) );
		wp_nonce_field( Event_Actions::nonce_action( Event_Actions::SAVE, $id ) );

		echo '<table class="form-table" role="presentation"><tbody>';
		$this->text_row( 'name', __( 'Name', 'skaut-dance-events' ), $values['name'], true, Event_Data::NAME_MAX_LENGTH );
		$this->text_row( 'venue', __( 'Venue', 'skaut-dance-events' ), $values['venue'], false, Event_Data::VENUE_MAX_LENGTH );
		$this->time_row( 'starts_at', __( 'Starts', 'skaut-dance-events' ), $values['starts_at'], true );
		$this->time_row( 'ends_at', __( 'Ends', 'skaut-dance-events' ), $values['ends_at'], true );
		$this->time_row( 'sales_start', __( 'Sales start', 'skaut-dance-events' ), $values['sales_start'], false );
		$this->time_row( 'sales_end', __( 'Sales end', 'skaut-dance-events' ), $values['sales_end'], false );
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="auto_cancel_unpaid" value="1" %2$s> %3$s</label></td></tr>',
			esc_html__( 'Unpaid orders', 'skaut-dance-events' ),
			checked( '1', $values['auto_cancel_unpaid'], false ),
			esc_html__( 'Cancel unpaid orders automatically after the payment deadline and grace period', 'skaut-dance-events' )
		);
		printf(
			'<tr><th scope="row"><label for="notes">%1$s</label></th><td><textarea id="notes" name="notes" rows="5" class="large-text" maxlength="%2$d">%3$s</textarea></td></tr>',
			esc_html__( 'Internal notes', 'skaut-dance-events' ),
			absint( Event_Data::NOTES_MAX_LENGTH ),
			esc_textarea( $values['notes'] )
		);
		echo '</tbody></table>';
		/* translators: %s: timezone name */
		printf( '<p class="description">%s</p>', esc_html( sprintf( __( 'Times are in the site timezone (%s).', 'skaut-dance-events' ), wp_timezone_string() ) ) );
		submit_button( null === $event ? __( 'Create Event', 'skaut-dance-events' ) : __( 'Save Changes', 'skaut-dance-events' ) );
		echo '</form>';

		if ( null !== $event ) {
			$this->render_status( $event, $id );
		}
	}

	/**
	 * Renders the status and the buttons for the allowed next statuses.
	 *
	 * @param Event $event The event.
	 * @param int   $id    The event ID.
	 */
	private function render_status( Event $event, int $id ): void {
		printf( '<h2>%s</h2>', esc_html__( 'Status', 'skaut-dance-events' ) );
		/* translators: %s: event status */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'Current status: %s', 'skaut-dance-events' ), self::status_label( $event->status ) ) ) );

		if ( Event_Status::Sales_Open === $event->status && ! $event->is_on_sale( current_datetime() ) ) {
			printf( '<p class="description">%s</p>', esc_html__( 'Sales are open, but the current time is outside the sales window.', 'skaut-dance-events' ) );
		}

		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Event_Actions::STATUS ) );
		printf( '<input type="hidden" name="event" value="%d">', absint( $id ) );
		printf( '<input type="hidden" name="version" value="%d">', absint( $event->version ) );
		wp_nonce_field( Event_Actions::nonce_action( Event_Actions::STATUS, $id ) );

		foreach ( $event->status->allowed_targets() as $target ) {
			printf(
				'<button type="submit" class="button" name="status" value="%s">%s</button> ',
				esc_attr( $target->value ),
				/* translators: %s: event status */
				esc_html( sprintf( __( 'Change to: %s', 'skaut-dance-events' ), self::status_label( $target ) ) )
			);
		}

		echo '</form>';

		if ( $event->status->is_deletable() ) {
			printf(
				'<p><a class="submitdelete" href="%s">%s</a></p>',
				esc_url(
					self::url(
						array(
							'action' => 'delete',
							'event'  => $id,
						)
					)
				),
				esc_html__( 'Delete event', 'skaut-dance-events' )
			);
		}
	}

	/**
	 * Renders the delete confirmation.
	 *
	 * @param Event $event The event.
	 */
	private function render_delete( Event $event ): void {
		$id = null === $event->id ? 0 : $event->id->value();

		printf( '<h1>%s</h1>', esc_html__( 'Delete Event', 'skaut-dance-events' ) );

		if ( ! $event->status->is_deletable() ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $this->error_message( 'forbidden' ) ) );

			return;
		}

		/* translators: %s: event name */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'Do you really want to delete the event "%s"? This cannot be undone.', 'skaut-dance-events' ), $event->data->name ) ) );
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Event_Actions::DELETE ) );
		printf( '<input type="hidden" name="event" value="%d">', absint( $id ) );
		printf( '<input type="hidden" name="version" value="%d">', absint( $event->version ) );
		wp_nonce_field( Event_Actions::nonce_action( Event_Actions::DELETE, $id ) );
		submit_button( __( 'Delete', 'skaut-dance-events' ), 'delete', 'submit', false );
		printf(
			' <a class="button" href="%s">%s</a></form>',
			esc_url(
				self::url(
					array(
						'action' => 'edit',
						'event'  => $id,
					)
				)
			),
			esc_html__( 'Cancel', 'skaut-dance-events' )
		);
	}

	/**
	 * Renders a text input row.
	 *
	 * @param string $field      The field.
	 * @param string $label      The label.
	 * @param string $value      The value.
	 * @param bool   $required   Whether the field is required.
	 * @param int    $max_length The maximum length.
	 */
	private function text_row( string $field, string $label, string $value, bool $required, int $max_length ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%1$s" value="%3$s" maxlength="%4$d"%5$s></td></tr>',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( $value ),
			absint( $max_length ),
			$required ? ' required aria-required="true"' : ''
		);
	}

	/**
	 * Renders a date and time input row.
	 *
	 * @param string $field    The field.
	 * @param string $label    The label.
	 * @param string $value    The value, `Y-m-d\TH:i`.
	 * @param bool   $required Whether the field is required.
	 */
	private function time_row( string $field, string $label, string $value, bool $required ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="datetime-local" id="%1$s" name="%1$s" value="%3$s"%4$s></td></tr>',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( $value ),
			$required ? ' required aria-required="true"' : ''
		);
	}

	/**
	 * Renders the message or error from the URL, or the given error.
	 *
	 * @param string|null $error An error code overriding the URL.
	 */
	private function render_notice( ?string $error ): void {
		$error ??= $this->query( 'error' );
		$message = $this->query( 'message' );

		if ( '' !== $error ) {
			printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html( $this->error_message( $error ) ) );
		} elseif ( '' !== $message ) {
			$text = match ( $message ) {
				'created' => __( 'Event created.', 'skaut-dance-events' ),
				'updated' => __( 'Event updated.', 'skaut-dance-events' ),
				'status'  => __( 'Event status changed.', 'skaut-dance-events' ),
				'deleted' => __( 'Event deleted.', 'skaut-dance-events' ),
				default   => '',
			};

			if ( '' !== $text ) {
				printf( '<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html( $text ) );
			}
		}
	}

	/**
	 * The translated message for an error code.
	 *
	 * @param string $error The error code.
	 */
	private function error_message( string $error ): string {
		$field = match ( $this->query( 'field' ) ) {
			'name'        => __( 'Name', 'skaut-dance-events' ),
			'venue'       => __( 'Venue', 'skaut-dance-events' ),
			'notes'       => __( 'Internal notes', 'skaut-dance-events' ),
			'starts_at'   => __( 'Starts', 'skaut-dance-events' ),
			'ends_at'     => __( 'Ends', 'skaut-dance-events' ),
			'sales_start' => __( 'Sales start', 'skaut-dance-events' ),
			'sales_end'   => __( 'Sales end', 'skaut-dance-events' ),
			default       => '',
		};

		return match ( $error ) {
			/* translators: %s: field label */
			'required'     => sprintf( __( '%s is required.', 'skaut-dance-events' ), $field ),
			/* translators: %s: field label */
			'too_long'     => sprintf( __( '%s is too long.', 'skaut-dance-events' ), $field ),
			/* translators: %s: field label */
			'invalid_date' => sprintf( __( '%s is not a valid date and time.', 'skaut-dance-events' ), $field ),
			/* translators: %s: field label */
			'before_start' => sprintf( __( '%s must be after the start.', 'skaut-dance-events' ), $field ),
			'conflict'     => __( 'Someone else changed this event in the meantime. Review the current values and try again.', 'skaut-dance-events' ),
			'forbidden'    => __( 'This change is not allowed in the current status of the event.', 'skaut-dance-events' ),
			'not_found'    => __( 'The event does not exist.', 'skaut-dance-events' ),
			default        => __( 'The request could not be processed.', 'skaut-dance-events' ),
		};
	}

	/**
	 * The form values: rejected input kept from the last attempt, the stored event, or defaults.
	 *
	 * @param Event|null $event The event, or null for a new one.
	 *
	 * @return array<string, string>
	 */
	private function form_values( ?Event $event ): array {
		$key  = Event_Actions::FORM_TRANSIENT . get_current_user_id();
		$kept = get_transient( $key );

		if ( is_array( $kept ) && '' !== $this->query( 'error' ) ) {
			delete_transient( $key );
			$values = array();

			foreach ( Event_Actions::FIELDS as $field ) {
				$values[ $field ] = is_string( $kept[ $field ] ?? null ) ? $kept[ $field ] : '';
			}

			return $values;
		}

		if ( null === $event ) {
			return array_merge( array_fill_keys( Event_Actions::FIELDS, '' ), array( 'auto_cancel_unpaid' => '1' ) );
		}

		$data = $event->data;

		return array(
			'name'               => $data->name,
			'venue'              => $data->venue,
			'notes'              => $data->notes,
			'starts_at'          => $this->input_time( $data->starts_at ),
			'ends_at'            => $this->input_time( $data->ends_at ),
			'sales_start'        => null === $data->sales_start ? '' : $this->input_time( $data->sales_start ),
			'sales_end'          => null === $data->sales_end ? '' : $this->input_time( $data->sales_end ),
			'auto_cancel_unpaid' => $data->auto_cancel_unpaid ? '1' : '',
		);
	}

	/**
	 * A time for a `datetime-local` input in the site timezone.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private function input_time( DateTimeImmutable $time ): string {
		return $time->setTimezone( wp_timezone() )->format( self::INPUT_TIME_FORMAT );
	}

	/**
	 * The event named in the URL, if it exists on the current site.
	 */
	private function requested_event(): ?Event {
		$id = absint( $this->query( 'event' ) );

		return 0 === $id ? null : $this->events->find( new Event_Id( $id ) );
	}

	/**
	 * A sanitized query argument of this read-only view.
	 *
	 * @param string $name The argument.
	 */
	private function query( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state; changes go through Event_Actions with nonces.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}
}

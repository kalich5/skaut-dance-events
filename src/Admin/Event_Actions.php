<?php
/**
 * Contains the Event_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Not_Deletable;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Event\Invalid_Event;
use SkautDance\Events\Domain\Event\Invalid_Event_Transition;

/**
 * Handles the event forms posted to `admin-post.php`: capability, nonce, validation, then redirect (PRG).
 */
final class Event_Actions {

	public const SAVE   = 'skaut_dance_events_save_event';
	public const STATUS = 'skaut_dance_events_event_status';
	public const DELETE = 'skaut_dance_events_delete_event';

	/**
	 * Prefix of the per-user transient that keeps rejected form values for the next screen.
	 */
	public const FORM_TRANSIENT = 'skaut_dance_events_event_form_';

	/**
	 * The form fields kept after a validation error.
	 */
	public const FIELDS = array( 'name', 'venue', 'notes', 'starts_at', 'ends_at', 'sales_start', 'sales_end', 'auto_cancel_unpaid', 'max_tickets' );

	private const TIME_FORMAT = 'Y-m-d\TH:i';

	/**
	 * Constructs the handlers.
	 *
	 * @param Event_Service $service The event use cases.
	 */
	public function __construct( private readonly Event_Service $service ) {}

	/**
	 * The nonce action for a form action and event.
	 *
	 * @param string $action The form action, e.g. `self::SAVE`.
	 * @param int    $id     The event ID, 0 for a new event.
	 */
	public static function nonce_action( string $action, int $id ): string {
		return $action . '_' . $id;
	}

	/**
	 * Handles the save form (`admin_post_*`).
	 */
	public function handle_save(): void {
		$this->redirect( $this->save( $this->posted() ) );
	}

	/**
	 * Handles the status form (`admin_post_*`).
	 */
	public function handle_status(): void {
		$this->redirect( $this->change_status( $this->posted() ) );
	}

	/**
	 * Handles the delete confirmation (`admin_post_*`).
	 */
	public function handle_delete(): void {
		$this->redirect( $this->delete( $this->posted() ) );
	}

	/**
	 * Creates or updates an event.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function save( array $input ): string {
		$id = $this->int( $input, 'event' );
		$this->authorize( self::SAVE, $id, $input );

		try {
			$data = $this->event_data( $input );

			if ( 0 === $id ) {
				return Events_Screen::url(
					array(
						'action'  => 'edit',
						'event'   => $this->service->create( $data )->value(),
						'message' => 'created',
					)
				);
			}

			$this->service->update( new Event_Id( $id ), $this->int( $input, 'version' ), $data );

			return Events_Screen::url(
				array(
					'action'  => 'edit',
					'event'   => $id,
					'message' => 'updated',
				)
			);
		} catch ( Invalid_Event $exception ) {
			set_transient( self::FORM_TRANSIENT . get_current_user_id(), $this->form_values( $input ), 5 * MINUTE_IN_SECONDS );

			return Events_Screen::url(
				array(
					'action' => 0 === $id ? 'new' : 'edit',
					'event'  => $id,
					'error'  => $exception->error_code,
					'field'  => $exception->field,
				)
			);
		} catch ( Concurrent_Modification ) {
			return $this->edit_error( $id, 'conflict' );
		} catch ( Not_Found ) {
			return Events_Screen::url( array( 'error' => 'not_found' ) );
		}
	}

	/**
	 * Moves an event to another status.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function change_status( array $input ): string {
		$id = $this->int( $input, 'event' );
		$this->authorize( self::STATUS, $id, $input );
		$status = Event_Status::tryFrom( $this->string( $input, 'status' ) );

		if ( null === $status || 0 === $id ) {
			return $this->edit_error( $id, 'forbidden' );
		}

		try {
			$this->service->change_status( new Event_Id( $id ), $this->int( $input, 'version' ), $status );
		} catch ( Invalid_Event_Transition ) {
			return $this->edit_error( $id, 'forbidden' );
		} catch ( Concurrent_Modification ) {
			return $this->edit_error( $id, 'conflict' );
		} catch ( Not_Found ) {
			return Events_Screen::url( array( 'error' => 'not_found' ) );
		}

		return Events_Screen::url(
			array(
				'action'  => 'edit',
				'event'   => $id,
				'message' => 'status',
			)
		);
	}

	/**
	 * Deletes an event in Draft or Preparing.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function delete( array $input ): string {
		$id = $this->int( $input, 'event' );
		$this->authorize( self::DELETE, $id, $input );

		if ( 0 === $id ) {
			return Events_Screen::url( array( 'error' => 'not_found' ) );
		}

		try {
			$this->service->delete( new Event_Id( $id ), $this->int( $input, 'version' ) );
		} catch ( Event_Not_Deletable ) {
			return $this->edit_error( $id, 'forbidden' );
		} catch ( Concurrent_Modification ) {
			return $this->edit_error( $id, 'conflict' );
		} catch ( Not_Found ) {
			return Events_Screen::url( array( 'error' => 'not_found' ) );
		}

		return Events_Screen::url( array( 'message' => 'deleted' ) );
	}

	/**
	 * Stops unless the user may manage events and the nonce is valid for this action and event.
	 *
	 * @param string                  $action The form action.
	 * @param int                     $id     The event ID, 0 for a new event.
	 * @param array<array-key, mixed> $input  The form input.
	 */
	private function authorize( string $action, int $id, array $input ): void {
		if ( ! current_user_can( Capability::Manage_Events->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage events.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( $this->string( $input, '_wpnonce' ), self::nonce_action( $action, $id ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}
	}

	/**
	 * The validated event fields from the form. Times are entered in the site timezone.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 *
	 * @throws Invalid_Event If a field is invalid.
	 */
	private function event_data( array $input ): Event_Data {
		return new Event_Data(
			sanitize_text_field( $this->string( $input, 'name' ) ),
			sanitize_text_field( $this->string( $input, 'venue' ) ),
			sanitize_textarea_field( $this->string( $input, 'notes' ) ),
			$this->required_time( $input, 'starts_at' ),
			$this->required_time( $input, 'ends_at' ),
			$this->optional_time( $input, 'sales_start' ),
			$this->optional_time( $input, 'sales_end' ),
			'1' === $this->string( $input, 'auto_cancel_unpaid' ),
			$this->max_tickets( $this->string( $input, 'max_tickets' ) )
		);
	}

	/**
	 * The ticket limit; anything but a whole number fails the range check.
	 *
	 * @param string $value The input.
	 */
	private function max_tickets( string $value ): int {
		$value = trim( $value );

		return 1 === preg_match( '/^[0-9]{1,4}$/', $value ) ? (int) $value : 0;
	}

	/**
	 * A required time field.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 * @param string                  $field The field.
	 *
	 * @throws Invalid_Event If the field is empty or malformed.
	 */
	private function required_time( array $input, string $field ): DateTimeImmutable {
		$time = $this->optional_time( $input, $field );

		if ( null === $time ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Event( $field, 'required' );
		}

		return $time;
	}

	/**
	 * An optional time field (`datetime-local`, site timezone).
	 *
	 * @param array<array-key, mixed> $input The form input.
	 * @param string                  $field The field.
	 *
	 * @throws Invalid_Event If the field is malformed.
	 */
	private function optional_time( array $input, string $field ): ?DateTimeImmutable {
		$value = $this->string( $input, $field );

		if ( '' === $value ) {
			return null;
		}

		$time = DateTimeImmutable::createFromFormat( '!' . self::TIME_FORMAT, $value, wp_timezone() );

		// Reject values PHP would silently roll over, e.g. 2027-02-30.
		if ( false === $time || $time->format( self::TIME_FORMAT ) !== $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Event( $field, 'invalid_date' );
		}

		return $time;
	}

	/**
	 * The submitted form fields, sanitized, to refill the form after an error.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 *
	 * @return array<string, string>
	 */
	private function form_values( array $input ): array {
		$values = array();

		foreach ( self::FIELDS as $field ) {
			$values[ $field ] = 'notes' === $field
				? sanitize_textarea_field( $this->string( $input, $field ) )
				: sanitize_text_field( $this->string( $input, $field ) );
		}

		return $values;
	}

	/**
	 * The edit screen URL with an error.
	 *
	 * @param int    $id    The event ID.
	 * @param string $error The error code.
	 */
	private function edit_error( int $id, string $error ): string {
		return Events_Screen::url(
			array(
				'action' => 'edit',
				'event'  => $id,
				'error'  => $error,
			)
		);
	}

	/**
	 * A form field as a string.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 * @param string                  $field The field.
	 */
	private function string( array $input, string $field ): string {
		return is_string( $input[ $field ] ?? null ) ? $input[ $field ] : '';
	}

	/**
	 * A form field as a non-negative integer.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 * @param string                  $field The field.
	 */
	private function int( array $input, string $field ): int {
		return absint( $this->string( $input, $field ) );
	}

	/**
	 * The unslashed POST data; the nonce is verified by each action.
	 *
	 * @return array<array-key, mixed>
	 */
	private function posted(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize() before any change.
		return wp_unslash( $_POST );
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url The URL.
	 */
	private function redirect( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}
}

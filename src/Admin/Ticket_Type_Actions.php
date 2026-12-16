<?php
/**
 * Contains the Ticket_Type_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Shared\Domain_Exception;
use SkautDance\Events\Domain\Ticket\Invalid_Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Data;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Locked;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;

/**
 * Handles the ticket type and seat assignment forms of the event edit screen (`admin-post.php`, ADR-0019).
 */
final class Ticket_Type_Actions {

	public const SAVE   = 'skaut_dance_events_save_ticket_type';
	public const DELETE = 'skaut_dance_events_delete_ticket_type';
	public const ASSIGN = 'skaut_dance_events_assign_seats';

	private const TIME_FORMAT = 'Y-m-d\TH:i';

	/**
	 * Constructs the handlers.
	 *
	 * @param Ticket_Type_Service $service The ticket type use cases.
	 */
	public function __construct( private readonly Ticket_Type_Service $service ) {}

	/**
	 * The nonce action for a form action, event and ticket type (0 for a new type or the assignment).
	 *
	 * @param string $action The form action.
	 * @param int    $event  The event ID.
	 * @param int    $type   The ticket type ID.
	 */
	public static function nonce_action( string $action, int $event, int $type ): string {
		return $action . '_' . $event . '_' . $type;
	}

	/**
	 * Handles the save form (`admin_post_*`).
	 */
	public function handle_save(): void {
		$this->redirect( $this->save( $this->posted() ) );
	}

	/**
	 * Handles the delete form (`admin_post_*`).
	 */
	public function handle_delete(): void {
		$this->redirect( $this->delete( $this->posted() ) );
	}

	/**
	 * Handles the seat assignment form (`admin_post_*`).
	 */
	public function handle_assign(): void {
		$this->redirect( $this->assign( $this->posted() ) );
	}

	/**
	 * Creates or updates a ticket type.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function save( array $input ): string {
		$event = $this->int( $input, 'event' );
		$type  = $this->int( $input, 'ticket_type' );
		$this->authorize( self::SAVE, $event, $type, $input );

		return $this->run(
			$event,
			$type,
			0 === $type ? 'ticket_created' : 'ticket_updated',
			function () use ( $input, $event, $type ): void {
				$data = $this->type_data( $input );

				if ( 0 === $type ) {
					$this->service->create( new Event_Id( $this->positive( $event ) ), $data );
				} else {
					$this->service->update( new Ticket_Type_Id( $type ), $this->int( $input, 'version' ), $data );
				}
			}
		);
	}

	/**
	 * Deletes a ticket type.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function delete( array $input ): string {
		$event = $this->int( $input, 'event' );
		$type  = $this->int( $input, 'ticket_type' );
		$this->authorize( self::DELETE, $event, $type, $input );

		return $this->run( $event, 0, 'ticket_deleted', fn() => $this->service->delete( new Ticket_Type_Id( $this->positive( $type ) ), $this->int( $input, 'version' ) ) );
	}

	/**
	 * Assigns ticket types to the tables and standalone seats; an empty choice leaves the object unassigned.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function assign( array $input ): string {
		$event = $this->int( $input, 'event' );
		$this->authorize( self::ASSIGN, $event, 0, $input );
		$types = array();

		foreach ( is_array( $input['types'] ?? null ) ? $input['types'] : array() as $object_id => $type ) {
			$type = is_string( $type ) ? absint( $type ) : 0;

			if ( 0 !== $type ) {
				$types[ sanitize_text_field( (string) $object_id ) ] = $type;
			}
		}

		return $this->run( $event, 0, 'seats_assigned', fn() => $this->service->assign( new Event_Id( $this->positive( $event ) ), $this->int( $input, 'version' ), $types ) );
	}

	/**
	 * Runs a change and maps its outcome to the edit screen URL.
	 *
	 * @param int      $event   The event ID.
	 * @param int      $type    The ticket type whose form stays open on an error, or 0.
	 * @param string   $message The success message code.
	 * @param callable $change  The change.
	 */
	private function run( int $event, int $type, string $message, callable $change ): string {
		$args = array(
			'action' => 'edit',
			'event'  => $event,
		);

		if ( 0 !== $type ) {
			$args['ticket_type'] = $type;
		}

		try {
			$change();
		} catch ( Invalid_Ticket_Type $exception ) {
			return Events_Screen::url(
				array_merge(
					$args,
					array(
						'error' => $exception->error_code,
						'field' => $exception->field,
					)
				)
			);
		} catch ( Ticket_Type_Locked ) {
			return Events_Screen::url( array_merge( $args, array( 'error' => 'ticket_locked' ) ) );
		} catch ( Concurrent_Modification ) {
			return Events_Screen::url( array_merge( $args, array( 'error' => 'conflict' ) ) );
		} catch ( Not_Found ) {
			return Events_Screen::url( array_merge( $args, array( 'error' => 'ticket_not_found' ) ) );
		}

		return Events_Screen::url(
			array(
				'action'  => 'edit',
				'event'   => $event,
				'message' => $message,
			)
		);
	}

	/**
	 * The validated ticket type fields from the form. Times are entered in the site timezone, prices in CZK.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 *
	 * @throws Invalid_Ticket_Type If a field is invalid.
	 */
	private function type_data( array $input ): Ticket_Type_Data {
		$kind     = Ticket_Kind::tryFrom( $this->string( $input, 'kind' ) ) ?? Ticket_Kind::Seated;
		$capacity = trim( $this->string( $input, 'capacity' ) );

		if ( Ticket_Kind::Standing === $kind && '' !== $capacity && 1 !== preg_match( '/^\d{1,9}$/', $capacity ) ) {
			throw new Invalid_Ticket_Type( 'capacity', 'invalid_number' );
		}

		return new Ticket_Type_Data(
			sanitize_text_field( $this->string( $input, 'name' ) ),
			sanitize_textarea_field( $this->string( $input, 'description' ) ),
			$kind,
			$this->money( $input, 'price' ) ?? throw new Invalid_Ticket_Type( 'price', 'required' ),
			Ticket_Kind::Seated === $kind ? $this->money( $input, 'table_price' ) : null,
			Ticket_Kind::Standing === $kind && '' !== $capacity ? (int) $capacity : null,
			$this->time( $input, 'sales_start' ),
			$this->time( $input, 'sales_end' ),
			Ticket_Visibility::tryFrom( $this->string( $input, 'visibility' ) ) ?? Ticket_Visibility::Public,
			'1' === $this->string( $input, 'active' )
		);
	}

	/**
	 * An optional amount in CZK, parsed exactly.
	 *
	 * @param array<array-key, mixed> $input The form input.
	 * @param string                  $field The field.
	 *
	 * @throws Invalid_Ticket_Type If the amount is malformed.
	 */
	private function money( array $input, string $field ): ?Money {
		$value = trim( $this->string( $input, $field ) );

		if ( '' === $value ) {
			return null;
		}

		try {
			return Money::from_decimal( $value, Currency::czk() );
		} catch ( Domain_Exception ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Ticket_Type( $field, 'invalid_amount' );
		}
	}

	/**
	 * An optional time field (`datetime-local`, site timezone).
	 *
	 * @param array<array-key, mixed> $input The form input.
	 * @param string                  $field The field.
	 *
	 * @throws Invalid_Ticket_Type If the field is malformed.
	 */
	private function time( array $input, string $field ): ?DateTimeImmutable {
		$value = $this->string( $input, $field );

		if ( '' === $value ) {
			return null;
		}

		$time = DateTimeImmutable::createFromFormat( '!' . self::TIME_FORMAT, $value, wp_timezone() );

		if ( false === $time || $time->format( self::TIME_FORMAT ) !== $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field name, not output.
			throw new Invalid_Ticket_Type( $field, 'invalid_date' );
		}

		return $time;
	}

	/**
	 * An ID that must be positive.
	 *
	 * @param int $id The ID from the form.
	 *
	 * @throws Not_Found If it is 0.
	 */
	private function positive( int $id ): int {
		if ( 0 === $id ) {
			throw new Not_Found( 'Missing ID.' );
		}

		return $id;
	}

	/**
	 * Stops unless the user may manage ticket types and the nonce is valid for this action, event and type.
	 *
	 * @param string                  $action The form action.
	 * @param int                     $event  The event ID.
	 * @param int                     $type   The ticket type ID, or 0.
	 * @param array<array-key, mixed> $input  The form input.
	 */
	private function authorize( string $action, int $event, int $type, array $input ): void {
		if ( ! current_user_can( Capability::Manage_Ticket_Types->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage ticket types.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( $this->string( $input, '_wpnonce' ), self::nonce_action( $action, $event, $type ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}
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

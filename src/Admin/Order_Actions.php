<?php
/**
 * Contains the Order_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use DateTimeImmutable;
use Exception;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Invalid_Order;
use SkautDance\Events\Domain\Order\Invalid_Order_Transition;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;

/**
 * Handles the order actions on `admin-post.php` (ADR-0030): cancel, extend, mark paid, edit details, resend the
 * order email. Capability, nonce bound to the operation and order, the order version, then redirect (PRG).
 */
final class Order_Actions {

	public const ACTION = 'skaut_dance_events_order';

	/**
	 * The operations.
	 */
	public const OPERATIONS = array( 'cancel', 'extend', 'pay', 'details', 'resend' );

	/**
	 * Constructs the handlers.
	 *
	 * @param Order_Service    $orders The order use cases.
	 * @param Wpdb_Email_Queue $emails The email queue.
	 * @param Clock            $clock  The clock.
	 */
	public function __construct(
		private readonly Order_Service $orders,
		private readonly Wpdb_Email_Queue $emails,
		private readonly Clock $clock
	) {}

	/**
	 * The nonce action of an operation on an order.
	 *
	 * @param string $operation The operation.
	 * @param int    $id        The order.
	 */
	public static function nonce_action( string $operation, int $id ): string {
		return self::ACTION . '_' . $operation . '_' . $id;
	}

	/**
	 * Handles a request (`admin_post_*`).
	 */
	public function handle(): void {
		wp_safe_redirect( $this->run( $this->request() ) );
		exit;
	}

	/**
	 * Runs an operation.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function run( array $input ): string {
		$operation = $this->string( $input, 'operation' );
		$id        = absint( $this->string( $input, 'order' ) );

		if ( ! current_user_can( Capability::Manage_Orders->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage orders.', 'skaut-dance-events' ), 403 );
		}

		if ( ! in_array( $operation, self::OPERATIONS, true ) || false === wp_verify_nonce( $this->string( $input, '_wpnonce' ), self::nonce_action( $operation, $id ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}

		try {
			$this->operate( $operation, $id, absint( $this->string( $input, 'version' ) ), $input );
		} catch ( Invalid_Order $exception ) {
			return $this->url(
				$id,
				array(
					'error' => $exception->error_code,
					'field' => $exception->field,
				)
			);
		} catch ( Invalid_Order_Transition ) {
			return $this->url( $id, array( 'error' => 'state' ) );
		} catch ( Concurrent_Modification ) {
			return $this->url( $id, array( 'error' => 'conflict' ) );
		} catch ( Not_Found ) {
			return Orders_Screen::url( array( 'error' => 'not_found' ) );
		}

		return $this->url( $id, array( 'message' => $operation ) );
	}

	/**
	 * Does an operation.
	 *
	 * @param string       $operation The operation.
	 * @param int          $id        The order.
	 * @param int          $version   The version the admin saw.
	 * @param array<mixed> $input     The request.
	 *
	 * @throws Invalid_Order If an input is invalid.
	 * @throws Not_Found     If the order has no order email to resend.
	 */
	private function operate( string $operation, int $id, int $version, array $input ): void {
		$user = get_current_user_id();
		$note = mb_substr( sanitize_textarea_field( $this->string( $input, 'note' ) ), 0, 500 );

		match ( $operation ) {
			'cancel'  => $this->orders->cancel( $id, $version, $user, '' === $note ? null : $note ),
			'extend'  => $this->orders->extend( $id, $version, $user, $this->due_at( $this->string( $input, 'due_at' ) ) ),
			'pay'     => '' === $note ? throw new Invalid_Order( 'note', 'required' ) : $this->orders->mark_paid( $id, $version, $user, $note ),
			'details' => $this->orders->update_details( $id, $version, $user, $this->customer( $input ), $this->attendees( $input ) ),
			default   => $this->emails->resend( $id, Email_Type::Order_Created, $this->clock->now() ) ? null : throw new Not_Found( 'No order email.' ),
		};
	}

	/**
	 * The new deadline from a `datetime-local` value in the site's timezone.
	 *
	 * @param string $value The value.
	 *
	 * @throws Invalid_Order If it is not a date and time.
	 */
	private function due_at( string $value ): DateTimeImmutable {
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
		} catch ( Exception ) {
			$date = false;
		}

		if ( false === $date ) {
			throw new Invalid_Order( 'due_at', 'invalid' );
		}

		return $date;
	}

	/**
	 * The edited contact.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @throws Invalid_Order If a field is invalid.
	 */
	private function customer( array $input ): Customer {
		return new Customer(
			sanitize_text_field( $this->string( $input, 'first_name' ) ),
			sanitize_text_field( $this->string( $input, 'last_name' ) ),
			sanitize_email( $this->string( $input, 'email' ) ),
			sanitize_text_field( $this->string( $input, 'phone' ) )
		);
	}

	/**
	 * The edited attendee names by order item.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return array<int, string>
	 */
	private function attendees( array $input ): array {
		$names = array();

		foreach ( is_array( $input['attendees'] ?? null ) ? $input['attendees'] : array() as $item => $name ) {
			if ( is_string( $name ) && absint( $item ) > 0 ) {
				$names[ absint( $item ) ] = sanitize_text_field( $name );
			}
		}

		return $names;
	}

	/**
	 * The order detail URL.
	 *
	 * @param int                       $id   The order.
	 * @param array<string, string|int> $args More arguments.
	 */
	private function url( int $id, array $args ): string {
		return Orders_Screen::url( array_merge( array( 'order' => $id ), $args ) );
	}

	/**
	 * A string field of the request.
	 *
	 * @param array<mixed> $input The request.
	 * @param string       $field The field.
	 */
	private function string( array $input, string $field ): string {
		return is_string( $input[ $field ] ?? null ) ? $input[ $field ] : '';
	}

	/**
	 * The posted form; changes never come from a GET link (ADR-0038).
	 *
	 * @return array<mixed>
	 */
	private function request(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in run() before any change.
		return wp_unslash( $_POST );
	}
}

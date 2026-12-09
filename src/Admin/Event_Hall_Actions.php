<?php
/**
 * Contains the Event_Hall_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Hall\Event_Hall_Locked;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;

/**
 * Handles assigning and removing the hall of an event (`admin-post.php`, ADR-0018).
 */
final class Event_Hall_Actions {

	public const ASSIGN = 'skaut_dance_events_assign_hall';
	public const REMOVE = 'skaut_dance_events_remove_hall';

	/**
	 * Constructs the handlers.
	 *
	 * @param Event_Hall_Service $service The event hall use cases.
	 */
	public function __construct( private readonly Event_Hall_Service $service ) {}

	/**
	 * The nonce action for a form action and event.
	 *
	 * @param string $action The form action.
	 * @param int    $id     The event ID.
	 */
	public static function nonce_action( string $action, int $id ): string {
		return $action . '_' . $id;
	}

	/**
	 * Handles the assign form (`admin_post_*`).
	 */
	public function handle_assign(): void {
		$this->redirect( $this->assign( $this->posted() ) );
	}

	/**
	 * Handles the remove form (`admin_post_*`).
	 */
	public function handle_remove(): void {
		$this->redirect( $this->remove( $this->posted() ) );
	}

	/**
	 * Copies a template into the event. A missing event leads to the list via the edit screen.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function assign( array $input ): string {
		$id = $this->int( $input, 'event' );
		$this->authorize( self::ASSIGN, $id, $input );
		$template = $this->int( $input, 'template' );

		if ( 0 === $id || 0 === $template ) {
			return $this->result( $id, 'error', 'template_not_found' );
		}

		return $this->run( $id, 'hall_assigned', 'template_not_found', fn() => $this->service->assign( new Event_Id( $id ), $this->int( $input, 'version' ), new Hall_Template_Id( $template ) ) );
	}

	/**
	 * Removes the hall of the event.
	 *
	 * @param array<array-key, mixed> $input The unslashed form input.
	 *
	 * @return string The URL to redirect to.
	 */
	public function remove( array $input ): string {
		$id = $this->int( $input, 'event' );
		$this->authorize( self::REMOVE, $id, $input );

		return $this->run( $id, 'hall_removed', 'not_found', fn() => $this->service->remove( new Event_Id( $id ), $this->int( $input, 'version' ) ) );
	}

	/**
	 * Runs a change and maps its outcome to the edit screen URL.
	 *
	 * @param int      $id        The event ID.
	 * @param string   $message   The success message code.
	 * @param string   $not_found The error code when something does not exist.
	 * @param callable $change    The change.
	 */
	private function run( int $id, string $message, string $not_found, callable $change ): string {
		try {
			$change();
		} catch ( Event_Hall_Locked ) {
			return $this->result( $id, 'error', 'hall_locked' );
		} catch ( Concurrent_Modification ) {
			return $this->result( $id, 'error', 'conflict' );
		} catch ( Not_Found ) {
			return $this->result( $id, 'error', $not_found );
		}

		return $this->result( $id, 'message', $message );
	}

	/**
	 * Stops unless the user may manage events and the nonce is valid for this action and event.
	 *
	 * @param string                  $action The form action.
	 * @param int                     $id     The event ID.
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
	 * The edit screen URL with a message or an error.
	 *
	 * @param int    $id   The event ID.
	 * @param string $kind `message` or `error`.
	 * @param string $code The code.
	 */
	private function result( int $id, string $kind, string $code ): string {
		return Events_Screen::url(
			array(
				'action' => 'edit',
				'event'  => $id,
				$kind    => $code,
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

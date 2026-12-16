<?php
/**
 * Contains the Checkin_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Checkin\Invalid_Checkin;

/**
 * The check-in and undo buttons of the door list (ADR-0035).
 */
final class Checkin_Actions {

	public const ACTION = 'skaut_dance_events_checkin';

	/**
	 * Constructs the actions.
	 *
	 * @param Checkin_Service $checkins The check-ins.
	 */
	public function __construct( private readonly Checkin_Service $checkins ) {}

	/**
	 * The nonce action of one button.
	 *
	 * @param string $operation `check_in` or `undo`.
	 * @param int    $item_id   The ticket.
	 */
	public static function nonce_action( string $operation, int $item_id ): string {
		return self::ACTION . '_' . $operation . '_' . $item_id;
	}

	/**
	 * Handles a button (`admin_post_` hook).
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in run().
		wp_safe_redirect( $this->run( wp_unslash( $_POST ) ) );
		exit;
	}

	/**
	 * Checks a ticket in or undoes it.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL back to the same search.
	 */
	public function run( array $input ): string {
		$operation = is_string( $input['operation'] ?? null ) ? $input['operation'] : '';
		$item      = is_string( $input['ticket'] ?? null ) ? absint( $input['ticket'] ) : 0;
		$event     = is_string( $input['event'] ?? null ) ? absint( $input['event'] ) : 0;
		$nonce     = is_string( $input['_wpnonce'] ?? null ) ? $input['_wpnonce'] : '';

		if ( ! current_user_can( Capability::Manage_Checkin->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to check tickets in.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( $nonce, self::nonce_action( $operation, $item ) ) ) {
			wp_die( esc_html__( 'The link has expired. Go back and try again.', 'skaut-dance-events' ), 403 );
		}

		$back = array(
			'event'  => $event,
			's'      => is_string( $input['s'] ?? null ) ? sanitize_text_field( $input['s'] ) : '',
			'ticket' => $item,
		);

		try {
			if ( Checkin_Service::UNDO === $operation ) {
				$this->checkins->undo( $item, $event, get_current_user_id() );
			} else {
				$this->checkins->check_in( $item, $event, get_current_user_id() );
			}
		} catch ( Invalid_Checkin $exception ) {
			return Checkin_Screen::url( $back + array( 'error' => $exception->error_code ) );
		}

		return Checkin_Screen::url( $back + array( 'message' => Checkin_Service::UNDO === $operation ? 'undone' : 'checked_in' ) );
	}
}

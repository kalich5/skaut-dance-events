<?php
/**
 * Contains the Privacy_Actions class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Event\Event_Repository;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;

/**
 * Anonymization of an order or of a whole event, confirmed by typing its VS or name (requirement 12, ADR-0039).
 */
final class Privacy_Actions {

	public const ACTION = 'skaut_dance_events_anonymize';

	/**
	 * Constructs the actions.
	 *
	 * @param Wpdb_Order_Anonymizer $anonymizer The anonymizer.
	 * @param Wpdb_Order_Query      $orders     The orders.
	 * @param Event_Repository      $events     The events.
	 * @param Clock                 $clock      The clock.
	 */
	public function __construct(
		private readonly Wpdb_Order_Anonymizer $anonymizer,
		private readonly Wpdb_Order_Query $orders,
		private readonly Event_Repository $events,
		private readonly Clock $clock
	) {}

	/**
	 * The nonce action.
	 *
	 * @param string $scope `order` or `event`.
	 * @param int    $id    The order or event.
	 */
	public static function nonce_action( string $scope, int $id ): string {
		return self::ACTION . '_' . $scope . '_' . $id;
	}

	/**
	 * Renders the form.
	 *
	 * @param string $scope   `order` or `event`.
	 * @param int    $id      The order or event.
	 * @param string $confirm What to type: the variable symbol or the event name.
	 */
	public static function form( string $scope, int $id, string $confirm ): void {
		$field = 'sde-anonymize-' . $scope . '-' . $id;

		printf( '<form method="post" action="%s" style="margin:0 0 1.5em">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="scope" value="%s"><input type="hidden" name="id" value="%d">', esc_attr( self::ACTION ), esc_attr( $scope ), absint( $id ) );
		wp_nonce_field( self::nonce_action( $scope, $id ) );
		printf(
			'<p class="description">%1$s</p><p><label for="%2$s">%3$s</label><br><input type="text" class="regular-text" id="%2$s" name="confirm" autocomplete="off" required></p>',
			esc_html( 'event' === $scope ? __( 'Removes names, emails, phones and attendee names of all orders of this event. Amounts, variable symbols, payments and history stay. Orders with a payment waiting for review are skipped. This cannot be undone.', 'skaut-dance-events' ) : __( 'Removes the buyer\'s name, email, phone and the attendee names. Amounts, the variable symbol, payments and history stay. The customer\'s order link stops working. This cannot be undone.', 'skaut-dance-events' ) ),
			esc_attr( $field ),
			esc_html( sprintf( /* translators: %s: variable symbol or event name */ __( 'To confirm, type: %s', 'skaut-dance-events' ), $confirm ) )
		);
		submit_button( 'event' === $scope ? __( 'Anonymize all orders of the event', 'skaut-dance-events' ) : __( 'Anonymize order', 'skaut-dance-events' ), 'delete', 'submit', false );
		echo '</form>';
	}

	/**
	 * Handles a request (`admin_post_*`).
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in run().
		wp_safe_redirect( $this->run( wp_unslash( $_POST ) ) );
		exit;
	}

	/**
	 * Anonymizes an order or an event.
	 *
	 * @param array<mixed> $input The request.
	 *
	 * @return string The URL to redirect to.
	 */
	public function run( array $input ): string {
		$scope   = 'event' === ( $input['scope'] ?? '' ) ? 'event' : 'order';
		$id      = is_string( $input['id'] ?? null ) ? absint( $input['id'] ) : 0;
		$confirm = is_string( $input['confirm'] ?? null ) ? trim( sanitize_text_field( $input['confirm'] ) ) : '';

		if ( ! current_user_can( Capability::Manage_Orders->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage orders.', 'skaut-dance-events' ), 403 );
		}

		if ( false === wp_verify_nonce( is_string( $input['_wpnonce'] ?? null ) ? $input['_wpnonce'] : '', self::nonce_action( $scope, $id ) ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please go back and try again.', 'skaut-dance-events' ), 403 );
		}

		return 'event' === $scope ? $this->event( $id, $confirm ) : $this->order( $id, $confirm );
	}

	/**
	 * Anonymizes one order.
	 *
	 * @param int    $id      The order.
	 * @param string $confirm The typed confirmation.
	 */
	private function order( int $id, string $confirm ): string {
		$order = $this->orders->find( $id );

		if ( null === $order ) {
			return Orders_Screen::url( array( 'error' => 'not_found' ) );
		}

		if ( (string) $order['variable_symbol'] !== $confirm ) {
			return Orders_Screen::url(
				array(
					'order' => $id,
					'error' => 'confirm',
				)
			);
		}

		$result = $this->anonymizer->anonymize( $id, get_current_user_id(), $this->clock->now() );

		return Orders_Screen::url(
			array(
				'order' => $id,
				Wpdb_Order_Anonymizer::UNRESOLVED === $result ? 'error' : 'message' => Wpdb_Order_Anonymizer::UNRESOLVED === $result ? 'unresolved' : 'anonymized',
			)
		);
	}

	/**
	 * Anonymizes the orders of an event.
	 *
	 * @param int    $id      The event.
	 * @param string $confirm The typed confirmation.
	 */
	private function event( int $id, string $confirm ): string {
		$event = $id > 0 ? $this->events->find( new Event_Id( $id ) ) : null;
		$url   = admin_url( 'admin.php?page=' . Overview_Screen::SLUG . '&event=' . $id );

		if ( null === $event || trim( $event->data->name ) !== $confirm ) {
			return add_query_arg( 'anonymize_error', 'confirm', $url );
		}

		$result = $this->anonymizer->event( $id, get_current_user_id(), $this->clock->now() );

		return add_query_arg(
			array(
				'anonymized' => $result['done'],
				'skipped'    => implode( ',', array_slice( $result['skipped'], 0, 50 ) ),
			),
			$url
		);
	}
}

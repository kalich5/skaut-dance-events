<?php
/**
 * Contains the Checkin_Controller class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

use SkautDance\Events\Admin\Checkin_Screen;
use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Checkin\Invalid_Checkin;
use SkautDance\Events\Hooks;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\WordPress\Ticket_Codes;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Scanning at the door (ADR-0046, ADR-0047): `POST /checkin/scan` shows the order of a QR code, `POST /checkin/tickets`
 * checks in the tickets the operator confirms. For check-in managers only; cookie requests need the REST nonce, as everywhere in WordPress.
 */
final class Checkin_Controller {

	private const LIMIT_ACTION = 'checkin_scan';

	/**
	 * The most tickets checked in by one request.
	 */
	private const MAX_ITEMS = 50;

	/**
	 * Constructs the controller.
	 *
	 * @param Checkin_Service    $service  The check-in rules.
	 * @param Wpdb_Checkin_Store $store    The tickets.
	 * @param Rate_Limiter       $limiter  Limits invalid codes per user.
	 */
	public function __construct(
		private readonly Checkin_Service $service,
		private readonly Wpdb_Checkin_Store $store,
		private readonly Rate_Limiter $limiter
	) {}

	/**
	 * Registers the routes.
	 *
	 * @param Hooks $hooks The hooks.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes (`rest_api_init` hook).
	 */
	public function register_routes(): void {
		$event = array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		);

		register_rest_route(
			Rest_Api::NAMESPACE,
			'/checkin/scan',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'scan' ),
				'permission_callback' => array( $this, 'can_check_in' ),
				'args'                => array(
					'event' => $event,
					'code'  => array(
						'type'      => 'string',
						'maxLength' => 200,
						'required'  => true,
					),
				),
			)
		);
		register_rest_route(
			Rest_Api::NAMESPACE,
			'/checkin/tickets',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'tickets' ),
				'permission_callback' => array( $this, 'can_check_in' ),
				'args'                => array(
					'event' => $event,
					'items' => array(
						'type'     => 'array',
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'minItems' => 1,
						'maxItems' => self::MAX_ITEMS,
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Whether the current user works at the door; WordPress answers 401 or 403 otherwise.
	 */
	public function can_check_in(): bool {
		return current_user_can( Capability::Manage_Checkin->value );
	}

	/**
	 * Describes the order of a code; checks nothing in.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function scan( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$client = 'user-' . get_current_user_id();

		if ( $this->limiter->blocked( self::LIMIT_ACTION, $client ) ) {
			return Rest_Api::too_many( __( 'Too many invalid codes. Wait a few minutes.', 'skaut-dance-events' ) );
		}

		$event   = (int) $request->get_param( 'event' );
		$scan    = Checkin_Service::scan( Ticket_Codes::codec(), (string) $request->get_param( 'code' ), $event );
		$tickets = 'order' === $scan['result'] ? $this->store->order_tickets( $scan['order'], $event ) : array();
		$result  = 'order' === $scan['result'] ? Checkin_Service::order_result( $tickets ) : $scan['result'];

		if ( 'invalid' === $result ) {
			// Logged without the code (ADR-0046).
			$this->limiter->hit( self::LIMIT_ACTION, $client );
		}

		return new WP_REST_Response(
			array(
				'result'  => $result,
				'message' => self::message( $result ),
				'order'   => array() === $tickets ? null : array(
					'holder'  => $tickets[0]['first_name'] . ' ' . $tickets[0]['last_name'],
					/* translators: 1: variable symbol, 2: number of tickets */
					'line'    => sprintf( _n( 'VS %1$s · %2$d ticket', 'VS %1$s · %2$d tickets', count( $tickets ), 'skaut-dance-events' ), $tickets[0]['variable_symbol'], count( $tickets ) ),
					'tickets' => array_map(
						static fn ( array $ticket ): array => array(
							'id'         => (int) $ticket['id'],
							'label'      => implode( ' · ', array_filter( array( (string) $ticket['type_name'], (string) ( $ticket['seat_key'] ?? $ticket['table_id'] ?? '' ), (string) $ticket['attendee_name'] ) ) ),
							'checked_in' => null !== $ticket['checked_in_at'],
							'state'      => Checkin_Screen::state( $ticket ),
						),
						$tickets
					),
				),
			)
		);
	}

	/**
	 * Checks in the confirmed tickets; each under the usual rules.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function tickets( WP_REST_Request $request ): WP_REST_Response {
		$event = (int) $request->get_param( 'event' );
		$done  = 0;
		$items = $request->get_param( 'items' );

		foreach ( array_unique( array_map( 'intval', is_array( $items ) ? $items : array() ) ) as $item ) {
			try {
				$this->service->check_in( $item, $event, get_current_user_id() );
				++$done;
			} catch ( Invalid_Checkin ) {
				continue;
			}
		}

		return new WP_REST_Response(
			array(
				'checked_in' => $done,
				/* translators: %d: number of tickets */
				'message'    => sprintf( _n( '%d ticket checked in.', '%d tickets checked in.', $done, 'skaut-dance-events' ), $done ),
			)
		);
	}

	/**
	 * The headline of a scan result.
	 *
	 * @param string $result The result.
	 */
	private static function message( string $result ): string {
		return match ( $result ) {
			'ready'       => __( 'Paid – confirm who is here', 'skaut-dance-events' ),
			'duplicate'   => __( 'Already checked in', 'skaut-dance-events' ),
			'unpaid'      => __( 'Not paid – do not let in', 'skaut-dance-events' ),
			'other_event' => __( 'Ticket for another event', 'skaut-dance-events' ),
			default       => __( 'Not a valid ticket', 'skaut-dance-events' ),
		};
	}
}

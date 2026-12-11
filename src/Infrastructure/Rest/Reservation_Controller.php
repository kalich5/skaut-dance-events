<?php
/**
 * Contains the Reservation_Controller class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

use DateTimeZone;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Domain\Reservation\Reservation;
use SkautDance\Events\Hooks;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Public reservation routes (ADR-0022). The visitor proves ownership with the token in the `X-SDE-Reservation`
 * header; there is no cookie, so there is nothing to forge across sites. Unknown, expired and foreign tokens get the
 * same 404.
 */
final class Reservation_Controller {

	public const HEADER = 'X-SDE-Reservation';

	public const CREATE_ROUTE = '/events/' . Rest_Api::ID . '/reservations';

	public const CURRENT_ROUTE = '/reservations/current';

	public const ITEMS_ROUTE = '/reservations/current/items';

	public const ITEM_ROUTE = '/reservations/current/items/(?P<item>[1-9][0-9]{0,18})';

	/**
	 * Constructs the controller.
	 *
	 * @param Reservation_Service $service The reservation use cases.
	 * @param Rate_Limiter        $limiter The limit on creating reservations.
	 */
	public function __construct( private readonly Reservation_Service $service, private readonly Rate_Limiter $limiter ) {}

	/**
	 * Hooks the route registration.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes (`rest_api_init`). Public on purpose: the token is the permission.
	 */
	public function register_routes(): void {
		$text = array(
			'type'      => 'string',
			'minLength' => 1,
			'maxLength' => 40,
		);

		register_rest_route( Rest_Api::NAMESPACE, self::CREATE_ROUTE, $this->route( WP_REST_Server::CREATABLE, 'create' ) );
		register_rest_route(
			Rest_Api::NAMESPACE,
			self::CURRENT_ROUTE,
			array(
				$this->route( WP_REST_Server::READABLE, 'get' ),
				$this->route( WP_REST_Server::DELETABLE, 'release' ),
			)
		);
		register_rest_route(
			Rest_Api::NAMESPACE,
			self::ITEMS_ROUTE,
			$this->route(
				WP_REST_Server::CREATABLE,
				'add',
				array(
					'seat'        => $text,
					'table'       => $text,
					'ticket_type' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'quantity'    => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
				)
			)
		);
		register_rest_route( Rest_Api::NAMESPACE, self::ITEM_ROUTE, $this->route( WP_REST_Server::DELETABLE, 'remove' ) );
	}

	/**
	 * Starts a reservation; rate limited per IP address and site.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response {
		$wait = $this->limiter->hit( 'reservation', $this->client() );

		if ( $wait > 0 ) {
			$response = $this->respond( Rest_Api::too_many( __( 'Too many reservations. Try again later.', 'skaut-dance-events' ) ) );
			$response->header( 'Retry-After', (string) $wait );

			return $response;
		}

		return $this->respond(
			function () use ( $request ): array {
				$created = $this->service->create( Rest_Api::id( $request ) );

				return array(
					'token'       => $created['token'],
					'reservation' => $this->json( $created['reservation'] ),
				);
			},
			201,
			__( 'The event does not exist.', 'skaut-dance-events' )
		);
	}

	/**
	 * The current reservation.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response {
		return $this->respond( fn(): array => $this->json( $this->service->get( $this->token( $request ) ) ) );
	}

	/**
	 * Releases the current reservation.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function release( WP_REST_Request $request ): WP_REST_Response {
		return $this->respond(
			function () use ( $request ): array {
				$this->service->release( $this->token( $request ) );

				return array( 'released' => true );
			}
		);
	}

	/**
	 * Adds a seat, a whole table or standing tickets; the body names exactly one of them.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function add( WP_REST_Request $request ): WP_REST_Response {
		$seat  = $request->get_param( 'seat' );
		$table = $request->get_param( 'table' );
		$type  = $request->get_param( 'ticket_type' );
		$token = $this->token( $request );

		if ( 1 !== count( array_filter( array( $seat, $table, $type ), static fn( mixed $value ): bool => null !== $value ) ) ) {
			return $this->respond( Rest_Api::bad_request( __( 'Name one seat, table or ticket type.', 'skaut-dance-events' ) ) );
		}

		return $this->respond(
			fn(): array => $this->json(
				match ( true ) {
					is_string( $seat ) => $this->service->add_seat( $token, $seat ),
					is_string( $table ) => $this->service->add_table( $token, $table ),
					default => $this->service->add_standing( $token, (int) $type, (int) ( $request->get_param( 'quantity' ) ?? 1 ) ),
				}
			)
		);
	}

	/**
	 * Removes an item.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function remove( WP_REST_Request $request ): WP_REST_Response {
		$item = $request->get_url_params()['item'] ?? '';

		return $this->respond( fn(): array => $this->json( $this->service->remove_item( $this->token( $request ), is_numeric( $item ) ? (int) $item : 0 ) ) );
	}

	/**
	 * A public route definition.
	 *
	 * @param string                              $methods  The methods.
	 * @param string                              $callback The method of this class.
	 * @param array<string, array<string, mixed>> $args     The body arguments.
	 *
	 * @return array<string, mixed>
	 */
	private function route( string $methods, string $callback, array $args = array() ): array {
		return array(
			'methods'             => $methods,
			'callback'            => array( $this, $callback ),
			'permission_callback' => '__return_true',
			'args'                => $args,
		);
	}

	/**
	 * Runs a use case and maps its exceptions; responses are never cached.
	 *
	 * @param WP_Error|callable(): array<string, mixed> $work      The use case, or an error to send.
	 * @param int<100, 599>                             $status    The success status.
	 * @param string|null                               $not_found The 404 message; null = the reservation one.
	 */
	private function respond( WP_Error|callable $work, int $status = 200, ?string $not_found = null ): WP_REST_Response {
		if ( $work instanceof WP_Error ) {
			$result = $work;
		} else {
			try {
				$result = new WP_REST_Response( $work(), $status );
			} catch ( Not_Found ) {
				$result = Rest_Api::not_found( $not_found ?? __( 'The reservation does not exist or has expired.', 'skaut-dance-events' ) );
			} catch ( Seat_Taken ) {
				$result = new WP_Error( 'sde_seat_taken', __( 'Someone else is holding this seat.', 'skaut-dance-events' ), array( 'status' => 409 ) );
			} catch ( Invalid_Reservation $exception ) {
				$result = Rest_Api::invalid( 'sde_invalid_reservation', __( 'This cannot be reserved.', 'skaut-dance-events' ), array( 'error' => $exception->error_code ) );
			}
		}

		$response = $result instanceof WP_Error ? rest_convert_error_to_response( $result ) : $result;
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * The token from the header; '' when missing.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	private function token( WP_REST_Request $request ): string {
		return (string) $request->get_header( self::HEADER );
	}

	/**
	 * The client address for the rate limit.
	 */
	private function client(): string {
		// shortcut: REMOTE_ADDR only; behind a reverse proxy all visitors share one limit, trust a forwarded header then.
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * The public shape of a reservation (`docs/API.md`). Prices are a quote; checkout prices again (ADR-0003).
	 *
	 * @param Reservation $reservation The reservation.
	 *
	 * @return array<string, mixed>
	 */
	private function json( Reservation $reservation ): array {
		$quote = $this->service->quote( $reservation );
		$items = array();

		foreach ( $reservation->items as $item ) {
			$line    = $quote['lines'][ $item->id ] ?? null;
			$items[] = array(
				'id'          => $item->id,
				'kind'        => match ( true ) {
					null === $item->object_id => 'standing',
					$item->whole_table => 'table',
					default => 'seat',
				},
				'ticket_type' => $item->ticket_type_id,
				'object_id'   => $item->object_id,
				'seats'       => $item->seats,
				'quantity'    => $item->quantity,
				'price'       => null === $line ? null : self::money( $line->total ),
			);
		}

		return array(
			'event'        => $reservation->event_id->value(),
			'expires_at'   => $reservation->expires_at->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
			'ticket_count' => $reservation->ticket_count(),
			'items'        => $items,
			'total'        => null === $quote['total'] ? null : self::money( $quote['total'] ),
		);
	}

	/**
	 * Money as exact minor units (ADR-0012).
	 *
	 * @param Money $money The amount.
	 *
	 * @return array{amount: int, currency: string}
	 */
	private static function money( Money $money ): array {
		return array(
			'amount'   => $money->minor_amount(),
			'currency' => $money->currency()->code(),
		);
	}
}

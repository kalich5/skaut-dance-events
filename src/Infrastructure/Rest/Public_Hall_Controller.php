<?php
/**
 * Contains the Public_Hall_Controller class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

use SkautDance\Events\Application\Frontend\Hall_Map;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Hooks;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Public, read-only routes for custom frontends (ADR-0015, ADR-0021): the hall of a public event and its availability.
 * The same read model as the block, so the API never shows more than the public map.
 */
final class Public_Hall_Controller {

	public const HALL_ROUTE = '/events/' . Rest_Api::ID . '/hall';

	public const AVAILABILITY_ROUTE = '/events/' . Rest_Api::ID . '/availability';

	/**
	 * Constructs the controller.
	 *
	 * @param Public_Hall_Map $maps The public read model.
	 */
	public function __construct( private readonly Public_Hall_Map $maps ) {}

	/**
	 * Hooks the route registration.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes (`rest_api_init`). Public on purpose: they return only what the public map shows.
	 */
	public function register_routes(): void {
		foreach ( array(
			self::HALL_ROUTE         => 'get_hall',
			self::AVAILABILITY_ROUTE => 'get_availability',
		) as $route => $callback ) {
			register_rest_route(
				Rest_Api::NAMESPACE,
				$route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, $callback ),
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * The hall, types and seats; briefly cacheable.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function get_hall( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$map = $this->map( $request );

		if ( null === $map ) {
			return self::not_found();
		}

		$response = new WP_REST_Response( Hall_Map_Json::hall( $map ) );
		$response->header( 'Cache-Control', 'public, max-age=60' );

		return $response;
	}

	/**
	 * The live seat states and counts; never cached.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function get_availability( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$map = $this->map( $request );

		if ( null === $map ) {
			return self::not_found();
		}

		$response = new WP_REST_Response( Hall_Map_Json::availability( $map ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * The map of the requested event, or null when it does not exist or is not public.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	private function map( WP_REST_Request $request ): ?Hall_Map {
		return $this->maps->for_event( Rest_Api::id( $request ) );
	}

	/**
	 * The same 404 for unknown and non-public events.
	 */
	private static function not_found(): WP_Error {
		return Rest_Api::not_found( __( 'The event does not exist.', 'skaut-dance-events' ) );
	}
}

<?php
/**
 * Contains the Hall_Layout_Controller class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Rest;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Domain\Hall\Invalid_Hall_Layout;
use SkautDance\Events\Hooks;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST routes of the hall editor (ADR-0017): read and replace the layout of a hall template of the current site.
 */
final class Hall_Layout_Controller {

	public const NAMESPACE = 'skaut-dance-events/v1';

	public const ROUTE = '/hall-templates/(?P<id>[1-9][0-9]{0,18})/layout';

	/**
	 * The largest accepted request body.
	 */
	public const MAX_BODY_BYTES = 1048576;

	/**
	 * Constructs the controller.
	 *
	 * @param Hall_Template_Service $service The hall template use cases.
	 */
	public function __construct( private readonly Hall_Template_Service $service ) {}

	/**
	 * Hooks the route registration.
	 *
	 * @param Hooks $hooks The hook registrar.
	 */
	public function register( Hooks $hooks ): void {
		$hooks->add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes (`rest_api_init`).
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_layout' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_layout' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Whether the current user may manage halls; WordPress answers 401 or 403 otherwise.
	 */
	public function can_manage(): bool {
		return current_user_can( Capability::Manage_Halls->value );
	}

	/**
	 * The layout and version of a template.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function get_layout( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$template = $this->service->get( $this->id( $request ) );
		} catch ( Not_Found ) {
			return $this->not_found();
		}

		return new WP_REST_Response(
			array(
				'layout'  => $template->layout->to_array(),
				'version' => $template->version,
			)
		);
	}

	/**
	 * Replaces the layout; the body is `{ "layout": {...}, "version": n }`.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	public function update_layout( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = (string) $request->get_body();

		if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
			return new WP_Error( 'sde_too_large', __( 'The layout is too large.', 'skaut-dance-events' ), array( 'status' => 413 ) );
		}

		try {
			$data = Hall_Layout::decode( $body );
		} catch ( Invalid_Hall_Layout ) {
			return $this->bad_request();
		}

		if ( ! is_array( $data ) || ! is_int( $data['version'] ?? null ) || ! array_key_exists( 'layout', $data ) ) {
			return $this->bad_request();
		}

		$id = $this->id( $request );

		try {
			$this->service->replace_layout( $id, $data['version'], Hall_Layout::from_array( $data['layout'] ) );
			$template = $this->service->get( $id );
		} catch ( Invalid_Hall_Layout $exception ) {
			return new WP_Error(
				'sde_invalid_layout',
				__( 'The layout is not valid.', 'skaut-dance-events' ),
				array(
					'status' => 422,
					'error'  => $exception->error_code,
					'path'   => $exception->path,
				)
			);
		} catch ( Concurrent_Modification ) {
			return new WP_Error( 'sde_conflict', __( 'Someone else changed this hall in the meantime.', 'skaut-dance-events' ), array( 'status' => 409 ) );
		} catch ( Not_Found ) {
			return $this->not_found();
		}

		return new WP_REST_Response(
			array(
				'version'     => $template->version,
				'seat_count'  => $template->layout->seat_count(),
				'table_count' => $template->layout->table_count(),
			)
		);
	}

	/**
	 * The template ID from the route; the pattern only matches positive integers.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 */
	private function id( WP_REST_Request $request ): Hall_Template_Id {
		$id = $request->get_url_params()['id'] ?? '';

		return new Hall_Template_Id( is_string( $id ) || is_int( $id ) ? (int) $id : 0 );
	}

	/**
	 * The 404 error.
	 */
	private function not_found(): WP_Error {
		return new WP_Error( 'sde_not_found', __( 'The hall does not exist.', 'skaut-dance-events' ), array( 'status' => 404 ) );
	}

	/**
	 * The 400 error.
	 */
	private function bad_request(): WP_Error {
		return new WP_Error( 'sde_bad_request', __( 'The request must be JSON with a layout and a version.', 'skaut-dance-events' ), array( 'status' => 400 ) );
	}
}

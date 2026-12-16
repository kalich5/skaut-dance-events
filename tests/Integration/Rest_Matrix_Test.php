<?php
/**
 * Contains the Rest_Matrix_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller;
use SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller;
use SkautDance\Events\Infrastructure\Rest\Reservation_Controller;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Lifecycle\Role_Installer;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Every REST route of the plugin against the ways a request can lack the right to it: no user, a user without the
 * capability, a session cookie without the REST nonce, no reservation token, an unknown token, an unknown event.
 * The routes are read from the REST server, so a new route without a row here fails (requirement 14, phase 33).
 * Only refusals and requests for missing records are dispatched, so nothing is written.
 *
 * @covers \SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller
 * @covers \SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller
 * @covers \SkautDance\Events\Infrastructure\Rest\Reservation_Controller
 */
final class Rest_Matrix_Test extends WP_UnitTestCase {

	/**
	 * An event and a template that do not exist.
	 */
	private const MISSING = 999999;

	/**
	 * A well-formed token of no reservation.
	 */
	private const FOREIGN_TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	/**
	 * Sets up a fresh REST server with the plugin routes and the roles.
	 */
	public function set_up(): void {
		global $wp_rest_server;

		parent::set_up();
		( new Role_Installer() )->provision();
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh server runs rest_api_init again.
		rest_get_server();
	}

	/**
	 * Resets the cookie authentication flag.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['wp_rest_auth_cookie'] );
		parent::tear_down();
	}

	/**
	 * Tests that every route and method has a row in the matrix.
	 */
	public function test_every_route_is_in_the_matrix(): void {
		$registered = array();

		foreach ( rest_get_server()->get_routes( Rest_Api::NAMESPACE ) as $route => $handlers ) {
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( $handler['methods'] ) as $method ) {
					$registered[] = $method . ' ' . $route;
				}
			}
		}

		$expected = array_merge( array_keys( self::guest_routes() ), array_keys( self::admin_routes() ), array_keys( self::checkin_routes() ), array( 'GET /' . Rest_Api::NAMESPACE ) );
		sort( $expected );
		$registered = array_values( array_unique( $registered ) );
		sort( $registered );
		$this->assertSame( $expected, $registered );
	}

	/**
	 * Tests the public routes: no user is needed, and an unknown event or a missing or unknown token is the same 404,
	 * so tokens and events cannot be probed.
	 */
	public function test_guest_routes(): void {
		foreach ( self::guest_routes() as $key => $path ) {
			list( $method ) = explode( ' ', $key, 2 );

			foreach ( array( '', self::FOREIGN_TOKEN ) as $token ) {
				$this->assertSame( 404, rest_get_server()->dispatch( self::guest_request( $method, $path, $token ) )->get_status(), $key . ( '' === $token ? ' without a token' : ' with an unknown token' ) );
			}
		}
	}

	/**
	 * A valid public request, so that only the token or the event decides.
	 *
	 * @param string $method The method.
	 * @param string $path   The path.
	 * @param string $token  The reservation token; '' for none.
	 *
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private static function guest_request( string $method, string $path, string $token ): WP_REST_Request {
		$request = new WP_REST_Request( $method, $path );

		if ( '' !== $token ) {
			$request->set_header( Reservation_Controller::HEADER, $token );
		}

		$body = array(
			'/checkout' => array(
				'customer' => array(
					'first_name' => 'Jana',
					'last_name'  => 'Nováková',
					'email'      => 'jana@example.org',
					'phone'      => '+420 777 123 456',
				),
				'consent'  => true,
			),
			'/items'    => array( 'seat' => 't1:1' ),
		);

		foreach ( $body as $suffix => $params ) {
			if ( str_ends_with( $path, $suffix ) ) {
				foreach ( $params as $name => $value ) {
					$request->set_param( $name, $value );
				}
			}
		}

		return $request;
	}

	/**
	 * Tests the admin routes: 401 without a user and for a session cookie without the nonce, 403 without the
	 * capability, allowed with it.
	 */
	public function test_admin_routes(): void {
		$manager = self::factory()->user->create( array( 'role' => 'sd_event_manager' ) );

		foreach ( self::admin_routes() as $key => $path ) {
			list( $method ) = explode( ' ', $key, 2 );

			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->dispatch( $method, $path ), $key . ' without a user' );

			foreach ( array( 'subscriber', 'sd_viewer', 'sd_checkin_manager', 'sd_payment_manager' ) as $role ) {
				wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
				$this->assertSame( 403, $this->dispatch( $method, $path ), $key . ' as ' . $role );
			}

			wp_set_current_user( $manager );
			$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core global.
			unset( $_REQUEST['_wpnonce'] );
			rest_cookie_check_errors( null );
			$this->assertSame( 401, $this->dispatch( $method, $path ), $key . ' with a cookie and no nonce' );
			unset( $GLOBALS['wp_rest_auth_cookie'] );

			wp_set_current_user( $manager );
			$this->assertNotContains( $this->dispatch( $method, $path ), array( 401, 403 ), $key . ' as an event manager' );
		}
	}

	/**
	 * Tests the scanning routes (ADR-0046): 401 without a user or without the nonce of a cookie session, 403 without
	 * the check-in capability, allowed for the door staff and event managers.
	 */
	public function test_checkin_routes(): void {
		foreach ( self::checkin_routes() as $key => $path ) {
			$request = static function () use ( $path ): WP_REST_Request {
				$request = new WP_REST_Request( 'POST', $path );
				$request->set_param( 'event', 1 );
				$request->set_param( 'code', 'x' );
				$request->set_param( 'items', array( 1 ) );

				return $request;
			};
			$status  = static fn (): int => rest_get_server()->dispatch( $request() )->get_status();

			wp_set_current_user( 0 );
			$this->assertSame( 401, $status(), $key . ' without a user' );

			foreach ( array( 'subscriber', 'sd_viewer', 'sd_payment_manager' ) as $role ) {
				wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
				$this->assertSame( 403, $status(), $key . ' as ' . $role );
			}

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_checkin_manager' ) ) );
			$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress core global.
			unset( $_REQUEST['_wpnonce'] );
			rest_cookie_check_errors( null );
			$this->assertSame( 401, $status(), $key . ' with a cookie and no nonce' );
			unset( $GLOBALS['wp_rest_auth_cookie'] );

			foreach ( array( 'sd_checkin_manager', 'sd_event_manager' ) as $role ) {
				wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
				$this->assertSame( 200, $status(), $key . ' as ' . $role );
			}
		}
	}

	/**
	 * The scanning routes.
	 *
	 * @return array<string, string> `METHOD route` => path.
	 */
	private static function checkin_routes(): array {
		return self::full(
			array(
				'POST /checkin/scan'    => '/checkin/scan',
				'POST /checkin/tickets' => '/checkin/tickets',
			)
		);
	}

	/**
	 * Dispatches a request without a body.
	 *
	 * @param string $method The method.
	 * @param string $path   The path.
	 *
	 * @return int The status.
	 */
	private function dispatch( string $method, string $path ): int {
		return rest_get_server()->dispatch( new WP_REST_Request( $method, $path ) )->get_status();
	}

	/**
	 * The public routes, with the path of an unknown event or item.
	 *
	 * @return array<string, string> `METHOD route` => path.
	 */
	private static function guest_routes(): array {
		return self::full(
			array(
				'GET ' . Public_Hall_Controller::HALL_ROUTE         => '/events/' . self::MISSING . '/hall',
				'GET ' . Public_Hall_Controller::AVAILABILITY_ROUTE => '/events/' . self::MISSING . '/availability',
				'POST ' . Reservation_Controller::CREATE_ROUTE      => '/events/' . self::MISSING . '/reservations',
				'GET ' . Reservation_Controller::CURRENT_ROUTE      => Reservation_Controller::CURRENT_ROUTE,
				'DELETE ' . Reservation_Controller::CURRENT_ROUTE   => Reservation_Controller::CURRENT_ROUTE,
				'POST ' . Reservation_Controller::ITEMS_ROUTE       => Reservation_Controller::ITEMS_ROUTE,
				'DELETE ' . Reservation_Controller::ITEM_ROUTE      => Reservation_Controller::CURRENT_ROUTE . '/items/1',
				'POST ' . Reservation_Controller::CHECKOUT_ROUTE    => Reservation_Controller::CHECKOUT_ROUTE,
			)
		);
	}

	/**
	 * The routes for logged-in managers, with the path of an unknown template.
	 *
	 * @return array<string, string> `METHOD route` => path.
	 */
	private static function admin_routes(): array {
		$routes = array();

		foreach ( array( 'GET', 'POST', 'PUT', 'PATCH' ) as $method ) {
			$routes[ $method . ' ' . Hall_Layout_Controller::ROUTE ] = '/hall-templates/' . self::MISSING . '/layout';
		}

		return self::full( $routes );
	}

	/**
	 * Prefixes the routes and paths with the namespace.
	 *
	 * @param array<string, string> $routes `METHOD route` => path.
	 *
	 * @return array<string, string>
	 */
	private static function full( array $routes ): array {
		$full = array();

		foreach ( $routes as $key => $path ) {
			list( $method, $route )                                = explode( ' ', $key, 2 );
			$full[ $method . ' /' . Rest_Api::NAMESPACE . $route ] = '/' . Rest_Api::NAMESPACE . $path;
		}

		return $full;
	}
}

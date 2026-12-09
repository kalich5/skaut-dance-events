<?php
/**
 * Contains the Hall_Layout_Rest_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Tests the hall layout REST endpoint through the plugin's own wiring.
 *
 * @covers \SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller
 */
final class Hall_Layout_Rest_Test extends WP_UnitTestCase {

	/**
	 * Sets up the roles and a fresh REST server.
	 */
	public function set_up(): void {
		global $wp_rest_server;

		parent::set_up();

		( new Role_Installer() )->provision();
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh server runs rest_api_init again.
		rest_get_server();
	}

	/**
	 * Tests that both methods are registered on the route.
	 */
	public function test_route_is_registered(): void {
		$routes = rest_get_server()->get_routes( Hall_Layout_Controller::NAMESPACE );
		$route  = '/' . Hall_Layout_Controller::NAMESPACE . Hall_Layout_Controller::ROUTE;

		$this->assertArrayHasKey( $route, $routes );
		$methods = array_merge( ...array_map( static fn( array $handler ): array => array_keys( $handler['methods'] ), $routes[ $route ] ) );
		$this->assertContains( 'GET', $methods );
		$this->assertContains( 'PUT', $methods );
	}

	/**
	 * Tests that only users who manage halls may read or write a layout.
	 */
	public function test_permissions(): void {
		$id = $this->template();

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get( $id )->get_status() );
		$this->assertSame( 401, $this->put( $id, Hall_Layout_Test::document(), 1 )->get_status() );

		$this->login( 'sd_payment_manager' );
		$this->assertSame( 403, $this->get( $id )->get_status() );
		$this->assertSame( 403, $this->put( $id, Hall_Layout_Test::document(), 1 )->get_status() );
		$this->assertSame( 1, $this->stored( $id )->version, 'A refused request changes nothing.' );
	}

	/**
	 * Tests reading and saving a layout, which bumps the version.
	 */
	public function test_get_and_put(): void {
		$id = $this->template();
		$this->login( 'sd_event_manager' );

		$response = $this->get( $id );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'layout', 'version' ), array_keys( (array) $response->get_data() ) );
		$this->assertSame( 1, $response->get_data()['version'] );

		$response = $this->put( $id, Hall_Layout_Test::document(), 1 );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'version'     => 2,
				'seat_count'  => 14,
				'table_count' => 2,
			),
			$response->get_data()
		);
		$this->assertEquals( Hall_Layout::from_array( Hall_Layout_Test::document() ), $this->stored( $id )->layout );
		$this->assertSame( 2, $this->get( $id )->get_data()['version'] );
	}

	/**
	 * Tests that a stale version is refused without changing the template.
	 */
	public function test_conflict(): void {
		$id = $this->template();
		$this->login( 'sd_event_manager' );
		$this->assertSame( 200, $this->put( $id, Hall_Layout_Test::document(), 1 )->get_status() );

		$response = $this->put( $id, Hall_Layout::empty( 2000, 1500 )->to_array(), 1 );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'sde_conflict', $response->get_data()['code'] );
		$this->assertSame( 2, $this->stored( $id )->version );
	}

	/**
	 * Tests that an invalid layout is refused with the path of the problem.
	 */
	public function test_invalid_layout(): void {
		$id = $this->template();
		$this->login( 'sd_event_manager' );
		$document                         = Hall_Layout_Test::document();
		$document['objects'][1]['number'] = $document['objects'][0]['number'];

		$response = $this->put( $id, $document, 1 );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'sde_invalid_layout', $response->get_data()['code'] );
		$this->assertSame( 'objects.1.number', $response->get_data()['data']['path'] );
		$this->assertSame( 'duplicate', $response->get_data()['data']['error'] );
		$this->assertSame( 1, $this->stored( $id )->version );
	}

	/**
	 * Tests malformed, oversized and unknown requests.
	 */
	public function test_bad_requests(): void {
		$id = $this->template();
		$this->login( 'sd_event_manager' );

		$this->assertSame( 400, $this->raw_put( $id, '{"layout":' )->get_status(), 'Malformed JSON.' );
		$this->assertSame( 400, $this->raw_put( $id, '{"layout":{}}' )->get_status(), 'No version.' );
		$this->assertSame( 400, $this->raw_put( $id, '{"layout":{},"version":"1"}' )->get_status(), 'The version is not an integer.' );
		$this->assertSame( 413, $this->raw_put( $id, '{"layout":{},"version":1,"pad":"' . str_repeat( 'x', Hall_Layout_Controller::MAX_BODY_BYTES ) . '"}' )->get_status() );
		$this->assertSame( 404, $this->get( $id + 1000 )->get_status() );
		$this->assertSame( 404, $this->put( $id + 1000, Hall_Layout_Test::document(), 1 )->get_status() );
		$this->assertSame( 1, $this->stored( $id )->version );
	}

	/**
	 * Tests that a request on one site never changes a template of another site.
	 */
	public function test_other_site_template_is_not_changed(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}

		$site_id = self::factory()->blog->create();
		switch_to_blog( $site_id );
		$this->assertTrue( ( new Migrator( Migrations::shipped() ) )->migrate() );
		$other = ( new Wpdb_Hall_Template_Repository( $wpdb ) )->insert( Hall_Template::create( 'Other site hall', '', Hall_Layout::empty( 1000, 1000 ), new DateTimeImmutable() ) );
		restore_current_blog();

		$this->login( 'sd_event_manager' );
		$this->put( $other->value(), Hall_Layout_Test::document(), 1 );

		switch_to_blog( $site_id );
		$this->assertSame( 1, ( new Wpdb_Hall_Template_Repository( $wpdb ) )->find( $other )?->version, 'The other site keeps its layout.' );
		restore_current_blog();
	}

	/**
	 * A new template on the current site.
	 */
	private function template(): int {
		global $wpdb;

		return ( new Wpdb_Hall_Template_Repository( $wpdb ) )->insert( Hall_Template::create( 'Sokolovna', '', Hall_Layout::empty( 2000, 1500 ), new DateTimeImmutable() ) )->value();
	}

	/**
	 * The stored template.
	 *
	 * @param int $id The template ID.
	 */
	private function stored( int $id ): Hall_Template {
		global $wpdb;

		$template = ( new Wpdb_Hall_Template_Repository( $wpdb ) )->find( new Hall_Template_Id( $id ) );
		$this->assertNotNull( $template );

		return $template;
	}

	/**
	 * Logs in a new user with the role.
	 *
	 * @param string $role The role.
	 */
	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * A GET request.
	 *
	 * @param int $id The template ID.
	 */
	private function get( int $id ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', $this->path( $id ) ) );
	}

	/**
	 * A PUT request with a layout document.
	 *
	 * @param int                  $id      The template ID.
	 * @param array<string, mixed> $layout  The layout.
	 * @param int                  $version The loaded version.
	 */
	private function put( int $id, array $layout, int $version ): WP_REST_Response {
		return $this->raw_put(
			$id,
			(string) wp_json_encode(
				array(
					'layout'  => $layout,
					'version' => $version,
				)
			)
		);
	}

	/**
	 * A PUT request with a raw body.
	 *
	 * @param int    $id   The template ID.
	 * @param string $body The body.
	 */
	private function raw_put( int $id, string $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'PUT', $this->path( $id ) );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $body );

		return rest_do_request( $request );
	}

	/**
	 * The route of a template.
	 *
	 * @param int $id The template ID.
	 */
	private function path( int $id ): string {
		return sprintf( '/%s/hall-templates/%d/layout', Hall_Layout_Controller::NAMESPACE, $id );
	}
}

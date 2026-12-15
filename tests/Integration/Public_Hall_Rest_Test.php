<?php
/**
 * Contains the Public_Hall_Rest_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Tests the public hall REST routes through the plugin's own wiring.
 *
 * @covers \SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller
 * @covers \SkautDance\Events\Infrastructure\Rest\Rest_Api
 * @covers \SkautDance\Events\Infrastructure\Rest\Hall_Map_Json
 */
final class Public_Hall_Rest_Test extends WP_UnitTestCase {

	/**
	 * The events.
	 *
	 * @var Wpdb_Event_Repository
	 */
	private Wpdb_Event_Repository $events;

	/**
	 * The event use cases.
	 *
	 * @var Event_Service
	 */
	private Event_Service $event_service;

	/**
	 * An event with the test hall and a type on table t1, in Draft.
	 *
	 * @var Event_Id
	 */
	private Event_Id $event;

	/**
	 * Sets up a fresh REST server, a visitor and an event.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh server runs rest_api_init again.
		rest_get_server();
		wp_set_current_user( 0 );

		$clock               = new WordPress_Clock();
		$templates           = new Wpdb_Hall_Template_Repository( $wpdb );
		$halls               = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$this->events        = new Wpdb_Event_Repository( $wpdb );
		$this->event_service = new Event_Service( $this->events, $clock );
		$this->event         = $this->event_service->create( Event_Test::data( array( 'notes' => 'Internal note' ) ) );

		$template_service = new Hall_Template_Service( $templates, $clock );
		$template         = $template_service->create( 'Sokolovna', '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		( new Event_Hall_Service( $this->events, $templates, $halls, $clock ) )->assign( $this->event, 1, $template );

		$service = new Ticket_Type_Service( $this->events, new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() ), $halls, $clock );
		$type    = $service->create( $this->event, Ticket_Type_Test::data() );
		$service->assign( $this->event, 2, array( 't1' => $type->value() ) );
	}

	/**
	 * Tests that both routes are public GET routes.
	 */
	public function test_routes_are_registered(): void {
		$routes = rest_get_server()->get_routes( Rest_Api::NAMESPACE );

		foreach ( array( Public_Hall_Controller::HALL_ROUTE, Public_Hall_Controller::AVAILABILITY_ROUTE ) as $route ) {
			$this->assertArrayHasKey( '/' . Rest_Api::NAMESPACE . $route, $routes );
			$this->assertSame( array( 'GET' => true ), $routes[ '/' . Rest_Api::NAMESPACE . $route ][0]['methods'] );
		}
	}

	/**
	 * Tests that unknown and non-public events give the same 404, and invalid IDs never match.
	 */
	public function test_not_public_is_not_found(): void {
		$unknown = $this->get( 'hall', '999999' );
		$this->assertSame( 404, $unknown->get_status() );

		foreach ( array( Event_Status::Draft, Event_Status::Preparing, Event_Status::Archived ) as $status ) {
			if ( Event_Status::Archived === $status ) {
				$this->status( Event_Status::Sales_Open );
				$this->status( Event_Status::Closed );
			}

			$this->status( $status );

			foreach ( array( 'hall', 'availability' ) as $what ) {
				$response = $this->get( $what, (string) $this->event->value() );
				$this->assertSame( 404, $response->get_status(), $status->value );
				$this->assertSame( $unknown->get_data(), $response->get_data(), 'The same body as for an unknown event.' );
			}
		}

		foreach ( array( '0', 'abc', '-1' ) as $id ) {
			$this->assertSame( 'rest_no_route', $this->get( 'hall', $id )->get_data()['code'] ?? null, $id );
		}
	}

	/**
	 * Tests the hall and availability of a public event, for a visitor who is not logged in.
	 */
	public function test_public_event(): void {
		$this->status( Event_Status::Preparing );
		$this->status( Event_Status::Sales_Open );

		$hall = $this->get( 'hall', (string) $this->event->value() );
		$this->assertSame( 200, $hall->get_status() );
		$this->assertSame( 'public, max-age=60', $hall->get_headers()['Cache-Control'] ?? null );
		$data = $hall->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( array( 'event', 'hall', 'ticket_types', 'seats' ), array_keys( $data ) );
		$this->assertStringNotContainsString( 'Internal note', (string) wp_json_encode( $data ) );
		$this->assertSame( 35000, $data['ticket_types'][0]['price']['amount'] );

		$availability = $this->get( 'availability', (string) $this->event->value() );
		$this->assertSame( 'no-store', $availability->get_headers()['Cache-Control'] ?? null );
		$json = (string) wp_json_encode( $availability->get_data() );
		$this->assertStringContainsString( '"t1:1":"available"', $json );
		$this->assertStringContainsString( '"available":8', $json );

		$this->status( Event_Status::Sales_Paused );
		$paused = (string) wp_json_encode( $this->get( 'availability', (string) $this->event->value() )->get_data() );
		$this->assertStringContainsString( '"sales":"paused"', $paused );
		$this->assertStringContainsString( '"t1:1":"unavailable"', $paused );
	}

	/**
	 * A GET request through the REST server.
	 *
	 * @param string $what `hall` or `availability`.
	 * @param string $id   The event ID as it appears in the URL.
	 */
	private function get( string $what, string $id ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', sprintf( '/%s/events/%s/%s', Rest_Api::NAMESPACE, $id, $what ) ) );
	}

	/**
	 * Moves the event to a status, unless it is there already.
	 *
	 * @param Event_Status $status The target status.
	 */
	private function status( Event_Status $status ): void {
		$event = $this->events->find( $this->event );

		if ( null !== $event && $event->status !== $status ) {
			$this->event_service->change_status( $this->event, $event->version, $status );
		}
	}
}

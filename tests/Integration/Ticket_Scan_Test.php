<?php
/**
 * Contains the Ticket_Scan_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use ReflectionClass;
use ReflectionMethod;
use SkautDance\Events\Admin\Checkin_Screen;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Frontend\Order_Block;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Rest\Rate_Limiter;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;
use SkautDance\Events\Infrastructure\WordPress\Ticket_Codes;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Tests QR tickets and scanning on the demo scenario (phase 37A, ADR-0046).
 *
 * @covers \SkautDance\Events\Infrastructure\Rest\Checkin_Controller
 * @covers \SkautDance\Events\Infrastructure\WordPress\Ticket_Codes
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store
 * @covers \SkautDance\Events\Admin\Checkin_Screen
 * @covers \SkautDance\Events\Infrastructure\WordPress\Email_Sender
 */
final class Ticket_Scan_Test extends WP_UnitTestCase {

	/**
	 * The demo event.
	 *
	 * @var int
	 */
	private int $event;

	/**
	 * Creates the demo scenario, the roles and a fresh REST server.
	 */
	public function set_up(): void {
		global $wp_rest_server;

		parent::set_up();
		( new Role_Installer() )->provision();
		$this->event    = $this->demo()->create( 1 )['event'];
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh server runs rest_api_init again.
		rest_get_server();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_checkin_manager' ) ) );
	}

	/**
	 * Tests scanning: check-in, the rest of the order, refusals and the limit on invalid codes.
	 */
	public function test_scan(): void {
		// Demo order 2: two seats, paid by bank; order 4: overdue.
		$paid   = $this->items( 'demo2@example.org' );
		$unpaid = $this->items( 'demo4@example.org' );
		$codes  = Ticket_Codes::codec();

		$first = $this->scan( $codes->encode( $this->event, $paid[0] ) );
		$this->assertSame( 'checked_in', $first['result'] );
		$this->assertSame( 'Petr Svoboda', $first['ticket']['holder'] );
		$this->assertSame( array( $paid[1] ), $first['pending'], 'The other ticket of the order.' );

		$this->assertSame( 'duplicate', $this->scan( $codes->encode( $this->event, $paid[0] ) )['result'] );
		$this->assertSame( 'unpaid', $this->scan( $codes->encode( $this->event, $unpaid[0] ) )['result'] );
		$this->assertSame( 'other_event', $this->scan( $codes->encode( $this->event + 1000, $paid[1] ) )['result'] );
		$this->assertNull( $this->scan( $codes->encode( $this->event + 1000, $paid[1] ) )['ticket'], 'Nothing about tickets of other events.' );

		$rest = $this->post(
			'/checkin/tickets',
			array(
				'event' => $this->event,
				'items' => array( $paid[1], $unpaid[0], $paid[1] ),
			)
		);
		$this->assertSame( 1, $rest->get_data()['checked_in'], 'Only the paid ticket, once.' );
		$this->assertSame(
			array(
				'checked_in' => 5,
				'paid'       => 11,
			),
			( new Wpdb_Checkin_Store( $GLOBALS['wpdb'] ) )->counts( $this->event ),
			'Three demo check-ins and these two.'
		);

		for ( $attempt = 0; $attempt < Rate_Limiter::LIMIT; $attempt++ ) {
			$this->assertSame( 'invalid', $this->scan( 'SDE1.1.1.' . str_repeat( 'A', 22 ) )['result'] );
		}

		$this->assertSame(
			429,
			$this->post(
				'/checkin/scan',
				array(
					'event' => $this->event,
					'code'  => 'x',
				)
			)->get_status(),
			'Guessing is limited.'
		);
	}

	/**
	 * Tests that the order page shows the QR codes of a paid order only, and the paid email carries them.
	 */
	public function test_codes_for_customers(): void {
		$query  = new Wpdb_Order_Query( $GLOBALS['wpdb'] );
		$block  = new Order_Block( dirname( __DIR__, 2 ) . '/skaut-dance-events.php', $query, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Rate_Limiter(), $this->clock() );
		$render = ( new ReflectionMethod( $block, 'tickets' ) );
		$paid   = $query->find( $this->order( 'demo2@example.org' ) );
		$this->assertNotNull( $paid );

		$tickets = $render->invoke( $block, $paid, true );
		$this->assertIsArray( $tickets );
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $tickets[0]['qr'] );
		$this->assertSame( '', $render->invoke( $block, $paid, false )[0]['qr'], 'No codes before payment.' );

		$sender = new Email_Sender( ( new ReflectionClass( Wpdb_Email_Queue::class ) )->newInstanceWithoutConstructor(), new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Email_Templates(), $this->clock(), $query );
		$images = ( new ReflectionMethod( $sender, 'tickets' ) )->invoke( $sender, (int) $paid['id'] );
		$this->assertIsArray( $images );

		if ( ! extension_loaded( 'gd' ) ) {
			$this->assertSame( array(), $images, 'Without GD the email only links the page.' );

			return;
		}

		$this->assertCount( 2, $images );
		$this->assertStringStartsWith( "\x89PNG", $images[0]['png'] );
		$html = ( new ReflectionMethod( Email_Sender::class, 'tickets_html' ) )->invoke( null, $images );
		$this->assertIsString( $html );
		$this->assertStringContainsString( 'src="cid:sde-ticket-1"', $html );
	}

	/**
	 * Tests the scanner on the Check-in screen.
	 */
	public function test_screen(): void {
		if ( ! defined( 'SKAUT_DANCE_EVENTS_FILE' ) || ! is_readable( dirname( (string) constant( 'SKAUT_DANCE_EVENTS_FILE' ) ) . '/build/checkin-scan.asset.php' ) ) {
			$this->markTestSkipped( 'Needs the built scripts.' );
		}

		$_GET = array( 'event' => (string) $this->event ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		ob_start();
		( new Checkin_Screen( new Wpdb_Event_Repository( $GLOBALS['wpdb'] ), new Wpdb_Checkin_Store( $GLOBALS['wpdb'] ), $this->clock() ) )->render();
		$html = (string) ob_get_clean();
		$_GET = array();

		$this->assertStringContainsString( 'class="sde-scan" hidden', $html, 'Shown by its script only.' );
		$this->assertStringContainsString( 'data-event="' . $this->event . '"', $html );
		$this->assertTrue( wp_script_is( Checkin_Screen::SCRIPT, 'enqueued' ) );
	}

	/**
	 * Tests that a code of one site is no ticket on another.
	 */
	public function test_sites_are_isolated(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}

		$code    = Ticket_Codes::codec()->encode( $this->event, $this->items( 'demo2@example.org' )[0] );
		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertTrue( ( new Migrator( Migrations::shipped() ) )->migrate() );
		$this->assertNull( Ticket_Codes::codec()->decode( $code ) );
		$this->assertSame(
			403,
			$this->post(
				'/checkin/scan',
				array(
					'event' => $this->event,
					'code'  => $code,
				)
			)->get_status(),
			'The door staff of one site has no role on another.'
		);
		( new Role_Installer() )->provision();
		add_user_to_blog( $site_id, get_current_user_id(), 'sd_checkin_manager' );
		wp_get_current_user()->for_site( $site_id );
		$this->assertSame( 'invalid', $this->scan( $code )['result'] );
		restore_current_blog();
	}

	/**
	 * Scans a code at the demo event.
	 *
	 * @param string $code The code.
	 *
	 * @return array<string, mixed>
	 */
	private function scan( string $code ): array {
		$response = $this->post(
			'/checkin/scan',
			array(
				'event' => $this->event,
				'code'  => $code,
			)
		);
		$this->assertSame( 200, $response->get_status() );

		return (array) $response->get_data();
	}

	/**
	 * Posts to a scanning route.
	 *
	 * @param string               $path   The path after the namespace.
	 * @param array<string, mixed> $params The parameters.
	 */
	private function post( string $path, array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/' . Rest_Api::NAMESPACE . $path );

		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * The tickets of a demo order.
	 *
	 * @param string $email The buyer.
	 *
	 * @return list<int>
	 */
	private function items( string $email ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test lookup.
		return array_values( array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE order_id = %d ORDER BY id', $wpdb->prefix . 'sd_order_items', $this->order( $email ) ) ) ) );
	}

	/**
	 * A demo order.
	 *
	 * @param string $email The buyer.
	 */
	private function order( string $email ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test lookup.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s AND event_id = %d', $wpdb->prefix . 'sd_orders', $email, $this->event ) );
	}

	/**
	 * The demo in the test transaction.
	 */
	private function demo(): Demo_Data {
		return new Demo_Data( $GLOBALS['wpdb'], new Savepoint_Transaction(), $this->clock() );
	}

	/**
	 * The fixed time.
	 */
	private function clock(): Fixed_Clock {
		return new Fixed_Clock( new DateTimeImmutable( '2026-12-16 10:00:00 UTC' ) );
	}
}

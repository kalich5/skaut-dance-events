<?php
/**
 * Contains the Ticket_Scan_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use ReflectionMethod;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Frontend\Order_Block;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Rest\Rate_Limiter;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;
use SkautDance\Events\Infrastructure\WordPress\Order_Link;
use SkautDance\Events\Infrastructure\WordPress\Order_Pdfs;
use SkautDance\Events\Infrastructure\WordPress\Ticket_Codes;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Tests order QR codes, the order PDF and scanning on the demo scenario (ADR-0046, ADR-0047).
 *
 * @covers \SkautDance\Events\Infrastructure\Rest\Checkin_Controller
 * @covers \SkautDance\Events\Infrastructure\WordPress\Ticket_Codes
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store
 * @covers \SkautDance\Events\Infrastructure\WordPress\Email_Sender
 * @covers \SkautDance\Events\Infrastructure\WordPress\Order_Pdfs
 * @covers \SkautDance\Events\Frontend\Order_Block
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
	 * Tests scanning an order and confirming part of it, refusals and the limit on invalid codes.
	 */
	public function test_scan(): void {
		// Demo order 2: two seats, paid by bank; order 4: overdue.
		$paid  = $this->order( 'demo2@example.org' );
		$codes = Ticket_Codes::codec();

		$scan = $this->scan( $codes->encode( $this->event, $paid ) );
		$this->assertSame( 'ready', $scan['result'] );
		$this->assertSame( 'Petr Svoboda', $scan['order']['holder'] );
		$this->assertCount( 2, $scan['order']['tickets'] );
		$this->assertSame( array( false, false ), array_column( $scan['order']['tickets'], 'checked_in' ), 'Nothing is checked in by scanning.' );

		// One guest is missing: the operator confirms only the first ticket.
		$first = $scan['order']['tickets'][0]['id'];
		$this->assertSame(
			1,
			$this->post(
				'/checkin/tickets',
				array(
					'event' => $this->event,
					'items' => array( $first, $first ),
				)
			)->get_data()['checked_in']
		);
		$again = $this->scan( $codes->encode( $this->event, $paid ) );
		$this->assertSame( 'ready', $again['result'], 'The second guest can still come.' );
		$this->assertSame( array( true, false ), array_column( $again['order']['tickets'], 'checked_in' ) );

		$this->post(
			'/checkin/tickets',
			array(
				'event' => $this->event,
				'items' => array_column( $again['order']['tickets'], 'id' ),
			)
		);
		$this->assertSame( 'duplicate', $this->scan( $codes->encode( $this->event, $paid ) )['result'] );

		$unpaid = $this->order( 'demo4@example.org' );
		$this->assertSame( 'unpaid', $this->scan( $codes->encode( $this->event, $unpaid ) )['result'] );
		$this->assertSame(
			0,
			$this->post(
				'/checkin/tickets',
				array(
					'event' => $this->event,
					'items' => $this->items( 'demo4@example.org' ),
				)
			)->get_data()['checked_in'],
			'Unpaid tickets stay out.'
		);

		$other = $this->scan( $codes->encode( $this->event + 1000, $paid ) );
		$this->assertSame( 'other_event', $other['result'] );
		$this->assertNull( $other['order'], 'Nothing about orders of other events.' );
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
	 * Tests the order PDF: only for paid orders, downloaded only with a valid link, attached to the paid email.
	 */
	public function test_pdf(): void {
		$query = new Wpdb_Order_Query( $GLOBALS['wpdb'] );
		$pdfs  = new Order_Pdfs( $query );
		$paid  = $this->order( 'demo2@example.org' );
		$found = $query->find( $paid );
		$this->assertNotNull( $found );

		$pdf = $pdfs->pdf( $paid );
		$this->assertNotNull( $pdf );
		$this->assertSame( 'tickets-' . $found['variable_symbol'] . '.pdf', $pdf['name'] );
		$this->assertStringStartsWith( '%PDF-', $pdf['bytes'] );
		$this->assertNull( $pdfs->pdf( $this->order( 'demo4@example.org' ) ), 'No tickets before payment.' );

		$block    = new Order_Block( dirname( __DIR__, 2 ) . '/skaut-dance-events.php', $query, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Rate_Limiter(), $this->clock(), $pdfs );
		$download = new ReflectionMethod( $block, 'download' );
		$token    = Order_Link::tokens()->create( get_current_blog_id(), $paid, (string) $found['variable_symbol'] );
		$this->assertSame( $pdf['name'], $download->invoke( $block, $token )['name'] );
		$this->assertNull( $download->invoke( $block, $token . 'x' ), 'A wrong link gets nothing.' );

		$queue = new Wpdb_Email_Queue( $GLOBALS['wpdb'] );
		$this->assertTrue( $queue->resend( $paid, Email_Type::Paid, $this->clock()->now() ) );
		$attached = array();
		$collect  = static function ( $mailer ) use ( &$attached ): void {
			$attached = array_merge( $attached, array_column( $mailer->getAttachments(), 2 ) );
		};
		add_action( 'phpmailer_init', $collect, 11 );
		( new Email_Sender( $queue, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Email_Templates(), $this->clock(), $pdfs ) )->send_due();
		remove_action( 'phpmailer_init', $collect, 11 );
		$this->assertSame( array( $pdf['name'] ), $attached );
	}

	/**
	 * Tests that a code of one site is no ticket on another.
	 */
	public function test_sites_are_isolated(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}

		$code    = Ticket_Codes::codec()->encode( $this->event, $this->order( 'demo2@example.org' ) );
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

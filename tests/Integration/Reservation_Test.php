<?php
/**
 * Contains the Reservation_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use ArrayObject;
use DateTimeImmutable;
use SkautDance\Events\Admin\Checkin_Actions;
use SkautDance\Events\Admin\Checkin_Screen;
use SkautDance\Events\Admin\Export_Actions;
use SkautDance\Events\Admin\Order_Actions;
use SkautDance\Events\Admin\Orders_Screen;
use SkautDance\Events\Admin\Overview_Screen;
use SkautDance\Events\Admin\Payment_Actions;
use SkautDance\Events\Admin\Privacy_Actions;
use SkautDance\Events\Admin\Privacy_Tools;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Order\Checkout_Service;
use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Application\Order\Order_Ticket;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Application\Report\Event_Overview;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Invalid_Order;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;
use SkautDance\Events\Frontend\Order_Block;
use SkautDance\Events\Infrastructure\Csv\Csv_Writer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\Rest\Rate_Limiter;
use SkautDance\Events\Infrastructure\Rest\Reservation_Controller;
use SkautDance\Events\Infrastructure\Rest\Rest_Api;
use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;
use SkautDance\Events\Infrastructure\WordPress\Export_Log;
use SkautDance\Events\Infrastructure\WordPress\Order_Link;
use SkautDance\Events\Infrastructure\WordPress\Order_Pdfs;
use SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use Throwable;
use WP_Block_Supports;
use WP_REST_Request;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests reservations against the database: holds, whole tables, limits, expiry, tokens and the REST controller.
 * Requests call the controller directly, so the savepoint transaction keeps the test isolated.
 *
 * @covers \SkautDance\Events\Application\Reservation\Reservation_Service
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository
 * @covers \SkautDance\Events\Infrastructure\Rest\Reservation_Controller
 * @covers \SkautDance\Events\Infrastructure\Rest\Rate_Limiter
 * @covers \SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0005_Reservations
 * @covers \SkautDance\Events\Application\Frontend\Public_Hall_Map
 * @covers \SkautDance\Events\Application\Order\Checkout_Service
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0006_Orders
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0007_Order_History
 * @covers \SkautDance\Events\Application\Order\Order_Service
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0008_Emails
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue
 * @covers \SkautDance\Events\Application\Payment\Payment_Matcher
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository
 * @covers \SkautDance\Events\Admin\Payment_Actions
 * @covers \SkautDance\Events\Admin\Order_Actions
 * @covers \SkautDance\Events\Admin\Checkin_Actions
 * @covers \SkautDance\Events\Admin\Privacy_Actions
 * @covers \SkautDance\Events\Admin\Privacy_Tools
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer
 * @covers \SkautDance\Events\Admin\Checkin_Screen
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store
 * @covers \SkautDance\Events\Admin\Export_Actions
 * @covers \SkautDance\Events\Infrastructure\WordPress\Export_Log
 * @covers \SkautDance\Events\Admin\Overview_Screen
 * @covers \SkautDance\Events\Application\Report\Event_Overview
 * @covers \SkautDance\Events\Frontend\Order_Block
 * @covers \SkautDance\Events\Infrastructure\WordPress\Order_Link
 * @covers \SkautDance\Events\Admin\Orders_Screen
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query
 * @covers \SkautDance\Events\Infrastructure\WordPress\Email_Sender
 * @covers \SkautDance\Events\Infrastructure\WordPress\Email_Templates
 */
final class Reservation_Test extends WP_UnitTestCase {

	private const CLIENT = '192.0.2.10';

	/**
	 * The clock, moved by the tests.
	 *
	 * @var Fixed_Clock
	 */
	private Fixed_Clock $clock;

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
	 * The reservations.
	 *
	 * @var Wpdb_Reservation_Repository
	 */
	private Wpdb_Reservation_Repository $reservations;

	/**
	 * The public map.
	 *
	 * @var Public_Hall_Map
	 */
	private Public_Hall_Map $maps;

	/**
	 * The service under test.
	 *
	 * @var Reservation_Service
	 */
	private Reservation_Service $service;

	/**
	 * The checkout.
	 *
	 * @var Checkout_Service
	 */
	private Checkout_Service $checkout;

	/**
	 * The email queue.
	 *
	 * @var Wpdb_Email_Queue
	 */
	private Wpdb_Email_Queue $emails;

	/**
	 * The event: tables t1 (8 seats) and t2 (5) of a public type, seat s1 of a hidden type, standing for 3; at most 10
	 * tickets per reservation; sales open.
	 *
	 * @var Event_Id
	 */
	private Event_Id $event;

	/**
	 * The standing type ID.
	 *
	 * @var int
	 */
	private int $standing;

	/**
	 * Sets up the event and the services.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		$this->clock         = new Fixed_Clock( new DateTimeImmutable( '2026-12-11 10:00:00 UTC' ) );
		$templates           = new Wpdb_Hall_Template_Repository( $wpdb );
		$halls               = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$types               = new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() );
		$this->events        = new Wpdb_Event_Repository( $wpdb );
		$this->reservations  = new Wpdb_Reservation_Repository( $wpdb, new Savepoint_Transaction() );
		$this->event_service = new Event_Service( $this->events, $this->clock );
		$this->event         = $this->event_service->create( Event_Test::data( array( 'max_tickets' => 10 ) ) );

		$template_service = new Hall_Template_Service( $templates, $this->clock );
		$template         = $template_service->create( 'Sokolovna', '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		( new Event_Hall_Service( $this->events, $templates, $halls, $this->clock ) )->assign( $this->event, 1, $template );

		$type_service   = new Ticket_Type_Service( $this->events, $types, $halls, $this->clock );
		$public         = $type_service->create( $this->event, Ticket_Type_Test::data( array( 'table_price' => Ticket_Type_Test::czk( 2500 ) ) ) );
		$hidden         = $type_service->create( $this->event, Ticket_Type_Test::data( array( 'visibility' => Ticket_Visibility::Hidden ) ) );
		$this->standing = $type_service->create(
			$this->event,
			Ticket_Type_Test::data(
				array(
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 3,
				)
			)
		)->value();
		$type_service->assign(
			$this->event,
			2,
			array(
				't1' => $public->value(),
				't2' => $public->value(),
				's1' => $hidden->value(),
			)
		);
		$this->status( Event_Status::Preparing );
		$this->status( Event_Status::Sales_Open );

		$this->maps     = new Public_Hall_Map( $this->events, $halls, $types, $this->clock, $this->reservations );
		$this->service  = new Reservation_Service( $this->maps, $this->reservations, $types, $this->clock );
		$this->emails   = new Wpdb_Email_Queue( $wpdb );
		$this->checkout = new Checkout_Service( $this->service, $this->maps, $types, new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails ), $this->clock, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ) );
	}

	/**
	 * Tests that a held seat cannot be held again, and that a table is held entirely or not at all.
	 */
	public function test_seats_and_tables(): void {
		$a = $this->new_token();
		$b = $this->new_token();
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $a );

		$this->assertSame( 1, $this->service->add_seat( $a, 't2:1' )->ticket_count() );
		$this->expect_throw( Seat_Taken::class, fn() => $this->service->add_seat( $b, 't2:1' ) );

		$table = $this->service->add_table( $b, 't1' );
		$this->assertSame( array( 't1:1', 't1:2', 't1:3', 't1:4', 't1:5', 't1:6', 't1:7', 't1:8' ), $table->items[0]->seats );
		$this->assertTrue( $table->items[0]->whole_table );
		$this->assertSame( 250000, $this->service->quote( $table )['total']?->minor_amount(), 'The whole-table price.' );

		$d = $this->new_token();
		$this->service->add_seat( $d, 't2:2' );
		$this->expect_throw( Seat_Taken::class, fn() => $this->service->add_table( $d, 't2' ), 'Own seats do not hide a seat of another.' );
		$this->assertSame( array( 't2:2' ), $this->service->get( $d )->items[0]->seats, 'The own seat is kept when the table fails.' );
		$this->service->release( $d );

		$c = $this->new_token();
		$this->expect_throw( Seat_Taken::class, fn() => $this->service->add_table( $c, 't2' ), 't2:1 is held by a.' );
		$this->assertSame( 0, $this->service->get( $c )->ticket_count(), 'Nothing of t2 was held.' );
		$this->assertCount( 9, $this->reservations->held_seats( $this->event, $this->clock->now() ) );

		$map = $this->maps->for_event( $this->event->value() );
		$this->assertNotNull( $map );
		$this->assertTrue( $map->seats['t1:1']['reserved'] );
		$this->assertFalse( $map->seats['t2:2']['reserved'] );

		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_table( $a, 's1' ), 'A standalone seat is not a table.' );
		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_seat( $a, 's1' ), 'A seat of a hidden type.' );
		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_seat( $a, 'nope' ) );

		$item = $this->service->get( $a )->items[0]->id;
		$this->expect_throw( Not_Found::class, fn() => $this->service->remove_item( $b, $item ), 'Another token cannot touch the item.' );
		$this->assertSame( array(), $this->service->remove_item( $a, $item )->items );
		$e = $this->new_token();
		$this->service->add_seat( $e, 't2:1' );
		$this->service->add_seat( $e, 't2:2' );
		$table = $this->service->add_table( $e, 't2' );
		$this->assertCount( 1, $table->items, 'The own seats became part of the whole table.' );
		$this->assertTrue( $table->items[0]->whole_table );
		$this->assertSame( 5, $table->ticket_count() );

		$this->service->release( $e );
		$this->service->release( $b );
		$this->assertSame( array(), $this->reservations->held_seats( $this->event, $this->clock->now() ) );
		$this->expect_throw( Not_Found::class, fn() => $this->service->get( $b ) );
	}

	/**
	 * Tests the ticket limit of the event and the standing capacity across reservations.
	 */
	public function test_limits(): void {
		$a = $this->new_token();
		$b = $this->new_token();

		$this->service->add_standing( $a, $this->standing, 2 );
		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_standing( $b, $this->standing, 2 ), 'Only 1 standing ticket is left.' );
		$this->service->add_standing( $b, $this->standing, 1 );
		$this->assertSame( 0, $this->maps->for_event( $this->event->value() )?->available[ $this->standing ] );

		$this->service->add_table( $a, 't1' );
		$this->assertSame( 10, $this->service->get( $a )->ticket_count() );

		try {
			$this->service->add_seat( $a, 't2:1' );
			$this->fail( 'The limit of 10 tickets was exceeded.' );
		} catch ( Invalid_Reservation $exception ) {
			$this->assertSame( 'limit_exceeded', $exception->error_code );
		}

		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_standing( $b, $this->standing, 0 ) );
	}

	/**
	 * Tests that an expired reservation blocks nothing, before and after the cleanup.
	 */
	public function test_expiry(): void {
		$a = $this->new_token();
		$this->service->add_seat( $a, 't2:1' );
		$this->service->add_standing( $a, $this->standing, 3 );

		$this->clock->now = $this->clock->now->modify( '+15 minutes' );

		$this->expect_throw( Not_Found::class, fn() => $this->service->get( $a ) );
		$b = $this->new_token();
		$this->service->add_seat( $b, 't2:1' );
		$this->assertSame( 4, $this->service->add_standing( $b, $this->standing, 3 )->ticket_count(), 'Expired holds are ignored without cron.' );

		$cleanup          = new Reservation_Cleanup( $this->reservations, $this->clock );
		$this->clock->now = $this->clock->now->modify( '+15 minutes' );
		$c                = $this->new_token();
		$cleanup->run();
		$this->assertSame( array(), $this->service->get( $c )->items, 'A fresh reservation survives the cleanup.' );
		$this->assertSame( 0, $this->reservations->delete_expired( $this->clock->now() ), 'The cleanup deleted the expired ones.' );

		$cleanup->schedule();
		$this->assertNotFalse( wp_next_scheduled( Reservation_Cleanup::HOOK ) );
		Reservation_Cleanup::unschedule();
		$this->assertFalse( wp_next_scheduled( Reservation_Cleanup::HOOK ) );
	}

	/**
	 * Tests that only public events with open sales take reservations.
	 */
	public function test_sales_must_be_open(): void {
		$this->expect_throw( Not_Found::class, fn() => $this->service->create( 999999 ) );

		$a = $this->new_token();
		$this->status( Event_Status::Sales_Paused );
		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->create( $this->event->value() ) );
		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_seat( $a, 't2:1' ) );
	}

	/**
	 * Tests the REST controller: status codes, the token header, no caching and the rate limit.
	 */
	public function test_rest(): void {
		$_SERVER['REMOTE_ADDR'] = self::CLIENT;
		delete_transient( 'sde_rl_' . md5( 'reservation|' . self::CLIENT ) );
		$controller = new Reservation_Controller( $this->service, $this->checkout, new Rate_Limiter() );
		$create     = new WP_REST_Request( 'POST', '/' . Rest_Api::NAMESPACE . '/events/' . $this->event->value() . '/reservations' );
		$create->set_url_params( array( 'id' => (string) $this->event->value() ) );

		$created = $controller->create( $create );
		$this->assertSame( 201, $created->get_status() );
		$this->assertSame( 'no-store', $created->get_headers()['Cache-Control'] ?? null );
		$data  = $created->get_data();
		$token = is_array( $data ) && is_string( $data['token'] ?? null ) ? $data['token'] : '';
		$this->assertSame( 0, $data['reservation']['ticket_count'] ?? null );

		$this->assertSame( 404, $controller->get( $this->request( 'GET', '' ) )->get_status(), 'No token.' );
		$this->assertSame( 404, $controller->get( $this->request( 'GET', str_repeat( 'a', 64 ) ) )->get_status(), 'Unknown token.' );
		$this->assertSame( 200, $controller->get( $this->request( 'GET', $token ) )->get_status() );

		$added = $controller->add( $this->request( 'POST', $token, array( 'seat' => 't2:1' ) ) );
		$this->assertSame( 200, $added->get_status() );
		$this->assertSame( 35000, $added->get_data()['total']['amount'] ?? null );
		$this->assertSame( 'seat', $added->get_data()['items'][0]['kind'] ?? null );

		$other = $this->new_token();
		$this->assertSame( 409, $controller->add( $this->request( 'POST', $other, array( 'seat' => 't2:1' ) ) )->get_status() );
		$invalid = $controller->add( $this->request( 'POST', $other, array( 'table' => 's1' ) ) );
		$this->assertSame( 422, $invalid->get_status() );
		$this->assertSame( 'not_a_table', $invalid->get_data()['data']['error'] ?? null );
		$this->assertSame( 400, $controller->add( $this->request( 'POST', $other ) )->get_status() );
		$this->assertSame(
			400,
			$controller->add(
				$this->request(
					'POST',
					$other,
					array(
						'seat'  => 't2:2',
						'table' => 't1',
					)
				)
			)->get_status()
		);

		$remove = $this->request( 'DELETE', $token );
		$remove->set_url_params( array( 'item' => (string) ( $added->get_data()['items'][0]['id'] ?? 0 ) ) );
		$this->assertSame( array(), $controller->remove( $remove )->get_data()['items'] ?? null );
		$this->assertSame( 200, $controller->release( $this->request( 'DELETE', $token ) )->get_status() );
		$this->assertSame( 404, $controller->release( $this->request( 'DELETE', $token ) )->get_status() );

		for ( $i = 1; $i < Rate_Limiter::LIMIT; $i++ ) {
			$this->assertSame( 201, $controller->create( $create )->get_status() );
		}

		$limited = $controller->create( $create );
		$this->assertSame( 429, $limited->get_status() );
		$this->assertGreaterThan( 0, (int) ( $limited->get_headers()['Retry-After'] ?? 0 ) );
	}

	/**
	 * Tests checkout: server prices, sold seats, standing capacity, the variable symbol and the stored data.
	 */
	public function test_checkout(): void {
		global $wpdb;

		$a = $this->new_token();
		$this->service->add_table( $a, 't1' );
		$this->service->add_standing( $a, $this->standing, 2 );
		$standing_item = $this->service->get( $a )->items[1]->id;

		$this->expect_throw( Invalid_Order::class, fn() => $this->checkout->checkout( $a, $this->customer(), array(), false ), 'Consent is required.' );
		$this->expect_throw( Invalid_Order::class, fn() => $this->checkout->checkout( $a, $this->customer(), array( 't1:1' => str_repeat( 'x', 101 ) ), true ) );

		$order = $this->checkout->checkout(
			$a,
			$this->customer(),
			array(
				't1:2'                => 'Eva Malá',
				$standing_item . '-2' => 'Petr',
			),
			true
		);
		$this->assertSame( '2026000001', (string) $order->variable_symbol );
		$this->assertSame( 250000 + 2 * 35000, $order->total->minor_amount(), 'Whole-table price plus two standing tickets.' );
		$this->assertSame( '2026-12-14 10:00:00', $order->due_at->format( 'Y-m-d H:i:s' ) );
		$this->expect_throw( Not_Found::class, fn() => $this->service->get( $a ), 'The reservation is gone.' );

		$orders = $wpdb->prefix . 'sd_orders';
		$items  = $wpdb->prefix . 'sd_order_items';
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $orders, $order->id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'pending_payment', 'jana@example.org', '320000', '2026-12-11 10:00:00' ), array( $row['status'] ?? '', $row['email'] ?? '', $row['total_amount'] ?? '', $row['consented_at'] ?? '' ) );
		$this->assertSame( '10', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE order_id = %d', $items, $order->id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '250000', $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(unit_amount) FROM %i WHERE order_id = %d AND table_id = %s', $items, $order->id, 't1' ) ), 'The table price spread over its seats.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'Eva Malá', 'Petr' ), $wpdb->get_col( $wpdb->prepare( 'SELECT attendee_name FROM %i WHERE order_id = %d AND attendee_name IS NOT NULL ORDER BY id', $items, $order->id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Sold seats and tickets stay taken without any reservation.
		$b = $this->new_token();
		$this->expect_throw( Seat_Taken::class, fn() => $this->service->add_seat( $b, 't1:3' ) );
		$this->expect_throw( Seat_Taken::class, fn() => $this->service->add_table( $b, 't1' ) );
		$this->expect_throw( Invalid_Reservation::class, fn() => $this->service->add_standing( $b, $this->standing, 2 ), 'Capacity 3, 2 sold.' );
		$this->service->add_standing( $b, $this->standing, 1 );
		$map = $this->maps->for_event( $this->event->value() );
		$this->assertNotNull( $map );
		$this->assertFalse( $map->seats['t1:3']['available'] );
		$this->assertFalse( $map->seats['t1:3']['reserved'] );
		$this->assertSame( 0, $map->available[ $this->standing ] );

		// The next order takes the next symbol; an expired reservation cannot be bought.
		$this->service->add_seat( $b, 't2:1' );
		$this->assertSame( '2026000002', (string) $this->checkout->checkout( $b, $this->customer(), array(), true )->variable_symbol );
		$c = $this->new_token();
		$this->service->add_seat( $c, 't2:2' );
		$this->clock->now = $this->clock->now->modify( '+15 minutes' );
		$this->expect_throw( Not_Found::class, fn() => $this->checkout->checkout( $c, $this->customer(), array(), true ) );

		// The year of the symbol is the site's: 31 December 23:30 UTC is already 2027 in Prague.
		update_option( 'timezone_string', 'Europe/Prague' );
		$this->clock->now = new DateTimeImmutable( '2026-12-31 23:30:00 UTC' );
		$d                = $this->new_token();
		$this->service->add_seat( $d, 't2:3' );
		$this->assertSame( '2027000001', (string) $this->checkout->checkout( $d, $this->customer(), array(), true )->variable_symbol );
	}

	/**
	 * Tests the order lifecycle: history, overdue, extension, cancellation after the grace period releasing
	 * the seat, the event setting that keeps unpaid orders, stale versions and paid orders.
	 */
	public function test_order_lifecycle(): void {
		global $wpdb;

		$orders  = new Order_Service( new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction() ), $this->clock );
		$history = $wpdb->prefix . 'sd_order_history';
		$ids     = array();

		foreach ( array( 't2:1', 't2:2', 't2:3' ) as $seat ) {
			$token = $this->new_token();
			$this->service->add_seat( $token, $seat );
			$ids[] = $this->checkout->checkout( $token, $this->customer(), array(), true )->id;
		}

		$this->assertSame( array( null, 'pending_payment', 'checkout' ), array_values( (array) $wpdb->get_row( $wpdb->prepare( 'SELECT from_status, to_status, reason FROM %i WHERE order_id = %d', $history, $ids[0] ), ARRAY_A ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Due 2026-12-14 10:00 UTC: all three become overdue.
		$this->clock->now = new DateTimeImmutable( '2026-12-14 09:59:59 UTC' );
		$this->assertSame( 0, $orders->expire() );
		$this->clock->now = new DateTimeImmutable( '2026-12-14 10:00:00 UTC' );
		$this->assertSame( 3, $orders->expire() );

		$orders->extend( $ids[1], 2, 1, new DateTimeImmutable( '2026-12-20 10:00:00 UTC' ) );
		$this->expect_throw( Concurrent_Modification::class, fn() => $orders->cancel( $ids[1], 2, 1 ), 'Stale version.' );
		$wpdb->update( $wpdb->prefix . 'sd_events', array( 'auto_cancel_unpaid' => 0 ), array( 'id' => $this->event->value() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->clock->now = new DateTimeImmutable( '2026-12-15 10:00:00 UTC' );
		$this->assertSame( 0, $orders->expire(), 'The event keeps unpaid orders.' );
		$wpdb->update( $wpdb->prefix . 'sd_events', array( 'auto_cancel_unpaid' => 1 ), array( 'id' => $this->event->value() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$orders->mark_paid( $ids[2], 2, 1, 'Cash' );
		$this->assertSame( 1, $orders->expire(), 'Only the overdue order past the grace period.' );

		$this->assertSame( array( 'cancelled', 'pending_payment', 'paid' ), array_map( fn( int $id ): string => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $wpdb->prefix . 'sd_orders', $id ) ), $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'checkout', 'deadline_passed', 'grace_expired' ), $wpdb->get_col( $wpdb->prepare( 'SELECT reason FROM %i WHERE order_id = %d AND actor IS NULL ORDER BY id', $history, $ids[0] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( '1', 'deadline_extended' ), array_values( (array) $wpdb->get_row( $wpdb->prepare( 'SELECT actor, reason FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1', $history, $ids[1] ), ARRAY_A ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// The cancelled order's seat is free again; the others stay sold.
		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$this->expect_throw( Seat_Taken::class, fn() => $this->service->add_seat( $token, 't2:2' ) );

		$orders->cancel( $ids[2], 3, 1, 'Refunded' );
		$this->service->add_seat( $token, 't2:3' );
	}

	/**
	 * Tests the customer emails: queued once with the order, sent with payment details, retried and given up,
	 * status emails, reminders and a log without content or addresses.
	 */
	public function test_emails(): void {
		global $wpdb;

		/**
		 * The sent emails.
		 *
		 * @var ArrayObject<int, array<string, mixed>> $sent
		 */
		$sent = new ArrayObject();
		/**
		 * Whether the transport fails.
		 *
		 * @var ArrayObject<int, bool> $fail
		 */
		$fail = new ArrayObject( array( false ) );
		add_filter(
			'pre_wp_mail',
			static function ( $result, array $atts ) use ( $sent, $fail ) {
				if ( $fail[0] ) {
					return false;
				}

				$sent->append( $atts );

				return true;
			},
			10,
			2
		);
		update_option( WordPress_Payee_Settings::ACCOUNT_OPTION, '19-2000145399/0800' );
		update_option( Email_Templates::SENDER_NAME_OPTION, 'Skaut "Ples"' );
		update_option( Email_Templates::option( Email_Type::Paid, 'subject' ), 'Hotovo {variable_symbol}' );

		$orders = new Order_Service( new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails ), $this->clock );
		$sender = new Email_Sender( $this->emails, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Email_Templates(), $this->clock );
		$queue  = $wpdb->prefix . 'sd_email_queue';
		$token  = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$order = $this->checkout->checkout( $token, $this->customer(), array(), true );

		$this->assertTrue( $this->emails->has_queued() );
		$this->assertSame( 1, $sender->send_due() );
		$this->assertSame( 0, $sender->send_due(), 'Sent once.' );
		$this->assertSame( 'jana@example.org', $sent[0]['to'] ?? null );
		$this->assertStringContainsString( (string) $order->variable_symbol, $sent[0]['subject'] ?? '' );
		$this->assertStringContainsString( 'CZ6508000000192000145399', $sent[0]['message'] ?? '' );
		$this->assertStringContainsString( 'From: Skaut Ples <', implode( "\n", (array) ( $sent[0]['headers'] ?? array() ) ) );

		// A failing transport retries after 5 and 30 minutes, then gives up.
		$fail[0] = true;
		$orders->mark_paid( $order->id, 1, 1 );

		foreach ( array( '+0 minutes', '+5 minutes', '+30 minutes' ) as $step ) {
			$this->clock->now = $this->clock->now->modify( $step );
			$this->assertSame( 0, $sender->send_due() );
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT status, attempts, last_error FROM %i WHERE order_id = %d AND type = %s', $queue, $order->id, 'paid' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'failed', '3', 'wp_mail failed' ), array_values( (array) $row ) );

		// Reminders: a pending order due within a day gets one; it is skipped once the order is paid.
		$fail[0] = false;
		$token   = $this->new_token();
		$this->service->add_seat( $token, 't2:2' );
		$second = $this->checkout->checkout( $token, $this->customer(), array(), true );
		$sender->send_due();
		$this->clock->now = $this->clock->now->modify( '+2 days 12 hours' );
		$sender->run();
		$this->assertStringContainsString( (string) $second->variable_symbol, $sent[ count( $sent ) - 1 ]['message'] ?? '' );
		$this->assertSame( 'sent', $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE order_id = %d AND type = %s', $queue, $second->id, 'payment_reminder' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$orders->cancel( $second->id, 1, 1 );
		$sender->send_due();
		$this->assertStringContainsString( (string) $second->variable_symbol, $sent[ count( $sent ) - 1 ]['message'] ?? '' );
		$this->assertSame( array( 'order_created', 'payment_reminder', 'cancelled' ), $wpdb->get_col( $wpdb->prepare( 'SELECT type FROM %i WHERE order_id = %d ORDER BY id', $queue, $second->id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_error LIKE %s', $queue, '%@%' ) ), 'No addresses in the log.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Tests payment matching on real orders: an exact payment pays the order and queues the paid email, a late
	 * payment is flagged, two partial payments add up, a manual action needs the capability and a nonce.
	 */
	public function test_payment_matching(): void {
		global $wpdb;

		$orders   = new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails );
		$payments = new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() );
		$matcher  = new Payment_Matcher( $payments, $orders, $this->clock );
		$placed   = array();

		foreach ( array( 't2:1', 't2:2', 't2:3' ) as $seat ) {
			$token = $this->new_token();
			$this->service->add_seat( $token, $seat );
			$placed[] = $this->checkout->checkout( $token, $this->customer(), array(), true );
		}

		( new Order_Service( $orders, $this->clock ) )->cancel( $placed[1]->id, 1, 1 );
		$total = $placed[0]->total->to_decimal();
		$half  = Money::from_decimal( $total, Currency::czk() )->minor_amount();
		$first = intdiv( $half, 2 );
		$csv   = "Datum;Objem;VS;ID pohybu\n16.12.2026;{$total};{$placed[0]->variable_symbol};a\n16.12.2026;{$total};{$placed[1]->variable_symbol};b\n"
			. '16.12.2026;' . number_format( $first / 100, 2, ',', '' ) . ";{$placed[2]->variable_symbol};c\n16.12.2026;" . number_format( ( $half - $first ) / 100, 2, ',', '' ) . ";{$placed[2]->variable_symbol};d\n16.12.2026;1;999;e\n";
		$payments->import( 'x.csv', 'fio', 1, ( new Statement_Parser() )->parse( $csv, Statement_Mapping::fio() ), $this->clock->now() );

		$this->assertSame( 2, $matcher->match_pending() );
		$this->assertSame(
			array( 'paid', 'cancelled', 'paid' ),
			array_map( fn ( $order ): string => (string) $orders->find( $order->id )?->status->value, $placed )
		);
		$this->assertSame( array( 'matched', 'needs_review', 'matched', 'matched', 'needs_review' ), $wpdb->get_col( $wpdb->prepare( 'SELECT status FROM %i ORDER BY bank_tx_id', $wpdb->prefix . 'sd_payments' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE order_id = %d AND type = %s', $wpdb->prefix . 'sd_email_queue', $placed[0]->id, 'paid' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Manual: resolve the late payment through the admin handler.
		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );
		$late    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE bank_tx_id = %s', $wpdb->prefix . 'sd_payments', 'b' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$actions = new Payment_Actions( new Statement_Parser(), $payments, $this->clock, $matcher );
		$url     = $actions->review(
			array(
				'_wpnonce' => wp_create_nonce( Payment_Actions::REVIEW ),
				'payment'  => (string) $late,
				'decision' => 'resolve',
				'note'     => 'Returned <b>by bank</b>',
			)
		);
		$this->assertStringContainsString( 'message=reviewed', $url );
		$this->assertSame( array( 'resolved', 'late', 'Returned by bank' ), array_values( (array) $wpdb->get_row( $wpdb->prepare( 'SELECT status, review_reason, note FROM %i WHERE id = %d', $wpdb->prefix . 'sd_payments', $late ), ARRAY_A ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->assertStringContainsString(
			'message=reviewed',
			$actions->review(
				array(
					'_wpnonce' => wp_create_nonce( Payment_Actions::REVIEW ),
					'payment'  => (string) $late,
					'decision' => 'reopen',
					'note'     => 'Not returned',
				)
			)
		);
		$this->assertSame( 'needs_review', $payments->find( $late )?->status );
		$this->assertSame( 2, $payments->count( true ) );
		$this->assertSame( 1, $payments->count( false, (string) $placed[1]->variable_symbol ) );
		$this->assertSame( 0, $payments->count( false, '%' ), 'LIKE wildcards are literal.' );
		$this->assertSame( 5, $payments->count( false, '', '2026-12-16', '2026-12-16' ) );
		$this->assertSame( 0, $payments->count( false, '', '2026-12-17' ) );
		$this->assertSame( array( 'x.csv', '5' ), array( $payments->batches( 5 )[0]['file_name'], $payments->batches( 5 )[0]['rows_imported'] ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );
		$this->expectException( WPDieException::class );
		$actions->match( array( '_wpnonce' => wp_create_nonce( Payment_Actions::MATCH ) ) );
	}

	/**
	 * Tests the order administration: list filters, detail escaping, actions with capability, nonce and version,
	 * resend, and the view of another site.
	 */
	public function test_order_admin(): void {
		global $wpdb;

		$orders  = new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails );
		$query   = new Wpdb_Order_Query( $wpdb );
		$actions = new Order_Actions( new Order_Service( $orders, $this->clock ), $this->emails, $this->clock );
		$token   = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$order = $this->checkout->checkout( $token, new Customer( 'Jana', '<b>Nová</b>', 'jana@example.org', '+420 777 123 456' ), array(), true );
		$vs    = (string) $order->variable_symbol;

		$this->assertSame( array( $vs ), array_column( $query->list( 0, 'pending_payment', 'jana@', 1, 10 ), 'variable_symbol' ) );
		$this->assertSame( array( $vs ), array_column( $query->list( 0, '', $vs, 1, 10 ), 'variable_symbol' ) );
		$this->assertSame( 0, $query->count( 0, 'paid', '' ) );
		$this->assertSame( 0, $query->count( 0, '', '%' ), 'LIKE wildcards are literal.' );

		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );
		$run  = fn ( string $operation, array $fields, int $version = 1 ): string => $actions->run(
			array_merge(
				array(
					'_wpnonce'  => wp_create_nonce( Order_Actions::nonce_action( $operation, $order->id ) ),
					'operation' => $operation,
					'order'     => (string) $order->id,
					'version'   => (string) $version,
				),
				$fields
			)
		);
		$item = (int) $query->children( 'items', $order->id )[0]['id'];

		$this->assertStringContainsString( 'error=required', $run( 'pay', array( 'note' => '' ) ) );
		$this->assertStringContainsString(
			'message=details',
			$run(
				'details',
				array(
					'first_name' => 'Jana',
					'last_name'  => 'Nováková',
					'email'      => 'jana@example.org',
					'phone'      => '+420 777 123 456',
					'attendees'  => array( $item => 'Eva <i>Malá</i>' ),
				)
			)
		);
		$this->assertSame( 'Eva Malá', $query->children( 'items', $order->id )[0]['attendee_name'] );
		$this->assertStringContainsString( 'error=conflict', $run( 'pay', array( 'note' => 'Cash' ), 1 ), 'A stale version is refused.' );

		$sender = new Email_Sender( $this->emails, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Email_Templates(), $this->clock );
		add_filter( 'pre_wp_mail', '__return_true' );
		$sender->send_due();
		$this->assertStringContainsString( 'message=resend', $run( 'resend', array(), 2 ) );
		$this->assertSame( 'pending', $query->children( 'emails', $order->id )[0]['status'] );

		$this->assertStringContainsString( 'message=pay', $run( 'pay', array( 'note' => 'Cash at the door' ), 2 ) );
		$this->assertSame( array( 'details_changed', 'paid' ), array_slice( array_column( $query->children( 'history', $order->id ), 'reason' ), 1 ) );
		$this->assertStringContainsString( 'error=state', $run( 'extend', array( 'due_at' => '2027-01-10T18:00' ), 3 ) );
		$this->assertStringContainsString( 'message=cancel', $run( 'cancel', array( 'note' => '' ), 3 ) );

		$_GET = array( 'order' => (string) $order->id ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		ob_start();
		( new Orders_Screen( $query ) )->render();
		$html = (string) ob_get_clean();
		$_GET = array();
		$this->assertStringContainsString( 'Cash at the door', $html );
		$this->assertStringNotContainsString( '<b>Nová</b>', $html, 'Names are escaped.' );
		$this->assertStringNotContainsString( 'name="operation" value="cancel"', $html, 'A cancelled order cannot be cancelled again.' );

		$this->expectException( WPDieException::class );
		$actions->run(
			array(
				'operation' => 'cancel',
				'order'     => (string) $order->id,
				'version'   => '4',
				'_wpnonce'  => wp_create_nonce( Order_Actions::nonce_action( 'pay', $order->id ) ),
			)
		);
	}

	/**
	 * Tests the guest order block: a valid link shows the order, a wrong or expired one shows nothing,
	 * wrong tokens are rate limited, and emails carry the link.
	 */
	public function test_order_page(): void {
		$query = new Wpdb_Order_Query( $GLOBALS['wpdb'] );
		$block = new Order_Block( dirname( __DIR__, 2 ) . '/skaut-dance-events.php', $query, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Rate_Limiter(), $this->clock, new Order_Pdfs( $query ) );
		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$order = $this->checkout->checkout( $token, new Customer( 'Jana', 'Nováková', 'jana@example.org', '+420 777 123 456' ), array( 't2:1' => '<b>Eva</b>' ), true );
		$link  = Order_Link::tokens()->create( get_current_blog_id(), $order->id, (string) $order->variable_symbol );
		$addr  = $_SERVER['REMOTE_ADDR'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Restored as is.
		// The block supports read the block being rendered.
		WP_Block_Supports::$block_to_render = array(
			'blockName' => 'skaut-dance-events/order',
			'attrs'     => array(),
		);
		$show                               = function ( string $value ) use ( $block ): string {
			$_GET[ Order_Link::PARAM ] = $value; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
			$html                      = $block->render();
			$_GET                      = array();

			return $html;
		};

		$html = $show( $link );
		$this->assertStringContainsString( (string) $order->variable_symbol, $html );
		$this->assertStringContainsString( 'data-label="Attendee"', $html, 'Cells name their column for the card layout.' );
		$this->assertStringNotContainsString( '<b>Eva</b>', $html );
		$this->assertStringNotContainsString( 'jana@example.org', $html, 'No contact data on the page.' );

		$wrong = $show( $order->id . '.' . str_repeat( '0', 64 ) );
		$this->assertStringNotContainsString( (string) $order->variable_symbol, $wrong );
		$this->assertStringContainsString( 'not valid', $wrong );

		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		update_option( Order_Link::PAGE_OPTION, $page );
		$this->assertStringContainsString( Order_Link::PARAM . '=' . rawurlencode( $link ), Order_Link::url( $order->id, (string) $order->variable_symbol ) );
		$sent = '';
		add_filter(
			'pre_wp_mail',
			static function ( mixed $result, array $atts ) use ( &$sent ): bool {
				$sent .= (string) $atts['message'];

				return true;
			},
			10,
			2
		);
		( new Email_Sender( $this->emails, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Email_Templates(), $this->clock ) )->send_due();
		$this->assertMatchesRegularExpression( '/<a href="[^"]*' . preg_quote( Order_Link::PARAM . '=' . $link, '/' ) . '"/', $sent, 'The order email links the order page.' );
		$html = ( new \ReflectionMethod( Email_Sender::class, 'html' ) )->invoke(
			null,
			'Hi {first_name}, see {order_link} or https://example.org/help',
			array(
				'{first_name}' => 'www.evil.example/pay',
				'{order_link}' => 'https://example.org/o?x=1',
			),
			''
		);
		$this->assertIsString( $html );
		$this->assertStringNotContainsString( 'href="http://www.evil', $html, 'Customer text is never linked.' );
		$this->assertStringContainsString( '<a href="https://example.org/help"', $html, 'The admin text keeps its links.' );
		$this->assertStringContainsString( '<a href="https://example.org/o?x=1">', $html );

		$_SERVER['REMOTE_ADDR'] = '192.0.2.7';

		for ( $attempt = 0; $attempt < Rate_Limiter::LIMIT; $attempt++ ) {
			$show( 'x' );
		}

		$this->assertStringNotContainsString( (string) $order->variable_symbol, $show( $link ), 'Blocked after too many wrong links.' );
		$_SERVER['REMOTE_ADDR'] = $addr;

		$late = new Order_Block( dirname( __DIR__, 2 ) . '/skaut-dance-events.php', $query, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Rate_Limiter(), new Fixed_Clock( new DateTimeImmutable( '2030-01-01 00:00 UTC' ) ), new Order_Pdfs( $query ) );
		$_GET = array( Order_Link::PARAM => $link ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		$this->assertStringNotContainsString( (string) $order->variable_symbol, $late->render(), 'The link expires after the event.' );
		$_GET                               = array();
		WP_Block_Supports::$block_to_render = null;
	}

	/**
	 * Tests the overview: orders by status, tickets by type, capacity, active holds and the screen's capability.
	 */
	public function test_overview(): void {
		global $wpdb;

		$orders  = new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails );
		$service = new Order_Service( $orders, $this->clock );
		$query   = new Wpdb_Order_Query( $wpdb );
		$placed  = array();

		foreach ( array( 't2:1', 't2:2', 't2:3', 't2:4' ) as $seat ) {
			$token = $this->new_token();
			$this->service->add_seat( $token, $seat );
			$placed[] = $this->checkout->checkout( $token, $this->customer(), array(), true )->id;
		}

		$service->mark_paid( $placed[0], 1, 1 );
		$service->cancel( $placed[1], 1, 1 );
		$this->clock->now = new DateTimeImmutable( '2026-12-14 10:00:01 UTC' );
		$service->expire();
		$service->extend( $placed[2], 2, 1, new DateTimeImmutable( '2026-12-20 10:00:00 UTC' ) );
		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:5' );
		$late     = $this->checkout->checkout( $token, $this->customer(), array(), true );
		$payments = new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() );
		$payments->import( 'x.csv', 'fio', 1, ( new Statement_Parser() )->parse( "Datum;Objem;VS;ID pohybu\n14.12.2026;{$late->total->to_decimal()};{$late->variable_symbol};a\n", Statement_Mapping::fio() ), $this->clock->now() );
		( new Payment_Matcher( $payments, $orders, $this->clock ) )->match_pending();
		$this->service->add_seat( $this->new_token(), 't1:1' );

		$counts = array();

		foreach ( $query->status_totals( $this->event->value() ) as $row ) {
			$counts[ $row['status'] ] = $row['orders'] . '/' . $row['tickets'];
		}

		ksort( $counts );
		$this->assertSame(
			array(
				'cancelled'       => '1/1',
				'overdue'         => '1/1',
				'paid'            => '2/2',
				'pending_payment' => '1/1',
			),
			$counts
		);
		$types = $query->type_totals( $this->event->value() );
		$this->assertSame( array( '4', '2' ), array( $types[0]['tickets'], $types[0]['paid_tickets'] ), 'Cancelled tickets are not sold.' );
		$this->assertSame(
			array( array( '2026-12-11', '3', '1' ), array( '2026-12-14', '1', '0' ) ),
			array_map( static fn ( array $row ): array => array( $row['day'], $row['orders'], $row['cancelled'] ), $query->daily_totals( $this->event->value(), 0 ) )
		);
		$this->assertSame( array( array( 'matched', '1', (string) $late->total->minor_amount() ) ), array_map( static fn ( array $row ): array => array( $row['status'], $row['payments'], $row['amount'] ), $query->payment_totals( $this->event->value() ) ) );

		$overview = new Event_Overview( new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() ), new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() ), $this->reservations, $this->clock );
		$event    = $this->events->find( $this->event );
		$this->assertNotNull( $event );
		$live = $overview->of( $event );
		$this->assertSame( array( 17, 1 ), array( $live['capacity'], $live['held'] ), '14 seats with a type and 3 standing; one seat held.' );

		( new Role_Installer() )->provision();
		$screen = new Overview_Screen( $this->events, $overview, $query, new Wpdb_Checkin_Store( $wpdb ), $this->clock );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );
		ob_start();
		$screen->render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '4 / 17', $html );
		$this->assertStringContainsString( '23.5 %', $html );
		$this->assertStringContainsString( 'Payment reconciliation', $html );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( WPDieException::class );
		$screen->render();
	}

	/**
	 * Tests the CSV exports: content, formula guard, payments filter, the log, capability and nonce.
	 */
	public function test_exports(): void {
		global $wpdb;

		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$order    = $this->checkout->checkout( $token, $this->customer(), array( 't2:1' => '=1+1' ), true );
		$payments = new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() );
		$payments->import( 'x.csv', 'fio', 1, ( new Statement_Parser() )->parse( "Datum;Objem;VS;ID pohybu\n11.12.2026;1;{$order->variable_symbol};a\n11.12.2026;2;999;b\n", Statement_Mapping::fio() ), $this->clock->now() );
		$actions = new Export_Actions( $this->events, new Wpdb_Order_Query( $wpdb ), $payments, new Wpdb_Checkin_Store( $wpdb ), $this->clock );
		$event   = $this->event->value();
		$export  = function ( string $type, int $event_id, array $filter = array() ) use ( $actions ): string {
			$job    = $actions->prepare(
				array_merge(
					$filter,
					array(
						'type'     => $type,
						'event'    => (string) $event_id,
						'_wpnonce' => wp_create_nonce( Export_Actions::nonce_action( $type, $event_id ) ),
					)
				)
			);
			$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- An in-memory stream.
			$this->assertIsResource( $stream );
			$actions->write( $job, $stream );
			rewind( $stream );

			return $job['file'] . "\n" . stream_get_contents( $stream );
		};

		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );

		$orders = $export( 'orders', $event );
		$this->assertStringStartsWith( 'spring-ball-orders-2026-12-11.csv' . "\n" . Csv_Writer::BOM . 'Variable symbol;Status;', $orders );
		$this->assertStringContainsString( $order->variable_symbol . ';Pending payment;Jana;Nováková;jana@example.org;' . "'+420", $orders, 'The phone starts with + and is written as text.' );
		$this->assertStringContainsString( ";'=1+1;", $export( 'tickets', $event ), 'A formula is written as text.' );
		$this->assertMatchesRegularExpression( "/jana@example\\.org;'\\+420[^;]*;1;1;/", $export( 'customers', $event ) );
		$all = $export( 'payments', 0 );
		$this->assertStringContainsString( ';999;', $all );
		$this->assertStringNotContainsString( ';999;', $export( 'payments', 0, array( 's' => (string) $order->variable_symbol ) ) );
		$this->assertSame( array( 'payments', 'payments', 'customers', 'tickets', 'orders' ), array_column( Export_Log::entries(), 'type' ) );
		$this->assertSame( 2, Export_Log::entries()[1]['rows'] );

		$this->expect_throw(
			WPDieException::class,
			fn() => $actions->prepare(
				array(
					'type'     => 'orders',
					'event'    => (string) $event,
					'_wpnonce' => wp_create_nonce( Export_Actions::nonce_action( 'orders', $event + 1 ) ),
				)
			),
			'A nonce of another event.'
		);
		$this->expect_throw( WPDieException::class, fn() => $export( 'orders', $event + 1000 ), 'An unknown event.' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );
		$this->expectException( WPDieException::class );
		$export( 'orders', $event );
	}

	/**
	 * Anonymization of an order and of an event, the refusal with a payment in review, and the WordPress
	 * personal data exporter and eraser (requirement 12, ADR-0039).
	 */
	public function test_anonymization(): void {
		global $wpdb;

		$anonymizer = new Wpdb_Order_Anonymizer( $wpdb, new Savepoint_Transaction() );
		$token      = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$done  = $this->checkout->checkout( $token, $this->customer(), array( 't2:1' => 'Eva Malá' ), true );
		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:2' );
		$review = $this->checkout->checkout( $token, new Customer( 'Karel', 'Revize', 'karel@example.org', '+420 777 000 222' ), array(), true );
		$token  = $this->new_token();
		$this->service->add_seat( $token, 't2:3' );
		$erased = $this->checkout->checkout( $token, new Customer( 'Petr', 'Výmaz', 'petr@example.org', '+420 777 000 333' ), array( 't2:3' => 'Ivo Malý' ), true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test fixture.
		$wpdb->insert(
			$wpdb->prefix . 'sd_payments',
			array(
				'batch_id'        => 1,
				'fingerprint'     => str_repeat( 'a', 64 ),
				'booked_on'       => '2027-01-05',
				'amount_minor'    => 100,
				'currency'        => 'CZK',
				'variable_symbol' => (string) $review->variable_symbol,
				'status'          => 'needs_review',
				'created_at'      => '2027-01-05 10:00:00',
			)
		);
		$orders = $wpdb->prefix . 'sd_orders';
		$row    = fn ( int $id ): array => (array) $wpdb->get_row( $wpdb->prepare( 'SELECT first_name, last_name, email, phone, variable_symbol, total_amount, anonymized_at FROM %i WHERE id = %d', $orders, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$before = $row( $done->id );

		$this->assertSame( Wpdb_Order_Anonymizer::DONE, $anonymizer->anonymize( $done->id, 1, $this->clock->now() ) );
		$after = $row( $done->id );
		$this->assertSame( array( '', 'anonymized', '', '' ), array( $after['first_name'], $after['last_name'], $after['email'], $after['phone'] ) );
		$this->assertSame( array( $before['variable_symbol'], $before['total_amount'] ), array( $after['variable_symbol'], $after['total_amount'] ), 'Financial records stay.' );
		$this->assertNotNull( $after['anonymized_at'] );
		$this->assertSame( array(), $anonymizer->attendees( $done->id ) );
		$this->assertSame( 'anonymized', $wpdb->get_var( $wpdb->prepare( 'SELECT reason FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'sd_order_history', $done->id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE order_id = %d AND status = %s', $wpdb->prefix . 'sd_email_queue', $done->id, 'pending' ) ), 'Nothing is sent to an empty address.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( Wpdb_Order_Anonymizer::ALREADY, $anonymizer->anonymize( $done->id, 1, $this->clock->now() ) );
		$this->assertSame( Wpdb_Order_Anonymizer::UNRESOLVED, $anonymizer->anonymize( $review->id, 1, $this->clock->now() ) );
		$this->assertSame( 'karel@example.org', $row( $review->id )['email'] );

		// The admin action: typed confirmation, then the event run skips the order in review.
		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );
		$actions = new Privacy_Actions( $anonymizer, new Wpdb_Order_Query( $wpdb ), $this->events, $this->clock );
		$run     = fn ( string $scope, int $id, string $confirm ): string => $actions->run(
			array(
				'scope'    => $scope,
				'id'       => (string) $id,
				'confirm'  => $confirm,
				'_wpnonce' => wp_create_nonce( Privacy_Actions::nonce_action( $scope, $id ) ),
			)
		);
		$this->assertStringContainsString( 'error=confirm', $run( 'order', $erased->id, 'wrong' ) );
		$this->assertSame( 'petr@example.org', $row( $erased->id )['email'], 'Nothing changes without the confirmation.' );

		// The WordPress personal data tools find the customer by email.
		$tools  = new Privacy_Tools( $anonymizer, $this->clock );
		$export = $tools->export( 'petr@example.org' );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertContains( 'Ivo Malý', array_column( $export['data'][0]['data'], 'value' ) );
		$this->assertArrayHasKey( Privacy_Tools::ID, $tools->exporters( array() ) );
		$this->assertArrayHasKey( Privacy_Tools::ID, $tools->erasers( array() ) );
		$this->assertSame( array( true, false ), array_values( array_slice( $tools->erase( 'petr@example.org' ), 0, 2 ) ) );
		$this->assertSame( array(), $tools->export( 'petr@example.org' )['data'] );
		$kept = $tools->erase( 'karel@example.org' );
		$this->assertTrue( $kept['items_retained'] );
		$this->assertStringContainsString( (string) $review->variable_symbol, $kept['messages'][0] ?? '' );

		$event = $this->events->find( $this->event );
		$this->assertNotNull( $event );
		$this->assertStringContainsString( 'anonymize_error=confirm', $run( 'event', $this->event->value(), 'wrong' ) );
		$result = $run( 'event', $this->event->value(), $event->data->name );
		$this->assertStringContainsString( 'anonymized=0', $result, 'The others were anonymized already.' );
		$this->assertStringContainsString( 'skipped=' . $review->variable_symbol, $result );
	}

	/**
	 * A checkout working from a snapshot must not sell an item removed in the meantime (ADR-0038).
	 */
	public function test_checkout_rechecks_items(): void {
		global $wpdb;

		$token = $this->new_token();
		$this->service->add_standing( $token, $this->standing, 1 );
		$stale = $this->service->get( $token );
		$this->service->remove_item( $token, $stale->items[0]->id );
		$orders = new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails );
		$price  = $stale->items[0]->quantity * 100;
		$ticket = new Order_Ticket( $this->standing, 'Standing', null, null, new Money( $price, Currency::czk() ), null );

		$this->expect_throw( Seat_Taken::class, fn() => $orders->place( $stale, $this->customer(), array( $ticket ), new Money( $price, Currency::czk() ), $this->clock->now()->modify( '+3 days' ), $this->clock->now() ), 'The removed item is not sold.' );
	}

	/**
	 * Tests the door list: search by each field, check-in of paid tickets only, duplicate, undo with log,
	 * the counts, the export, capability and nonce.
	 */
	public function test_checkin(): void {
		global $wpdb;

		$orders = new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), $this->emails );
		$store  = new Wpdb_Checkin_Store( $wpdb );
		$token  = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );
		$this->service->add_seat( $token, 't2:2' );
		$paid  = $this->checkout->checkout( $token, $this->customer(), array( 't2:1' => 'Eva Malá' ), true );
		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:3' );
		$this->checkout->checkout( $token, new Customer( '=HYPERLINK("x")', 'Dlužník', 'petr@example.org', '+420 777 000 111' ), array(), true );
		( new Order_Service( $orders, $this->clock ) )->mark_paid( $paid->id, 1, 1 );
		$event = $this->event->value();

		$this->assertSame( array( 'Eva Malá' ), array_column( $store->search( $event, 'eva' ), 'attendee_name' ) );
		$this->assertCount( 2, $store->search( $event, 'Jana Nov' ), 'Buyer name.' );
		$this->assertCount( 2, $store->search( $event, (string) $paid->variable_symbol ) );
		$this->assertCount( 1, $store->search( $event, 't2:3' ) );
		$this->assertCount( 3, $store->search( $event, 't2' ), 'Table.' );
		$this->assertSame( array(), $store->search( $event, '%' ) );

		$eva     = (int) $store->search( $event, 'eva' )[0]['id'];
		$petr    = (int) $store->search( $event, 'Dlužník' )[0]['id'];
		$actions = new Checkin_Actions( new Checkin_Service( $store, $this->clock ) );
		$run     = fn ( string $operation, int $ticket ): string => $actions->run(
			array(
				'operation' => $operation,
				'ticket'    => (string) $ticket,
				'event'     => (string) $event,
				's'         => 'eva',
				'_wpnonce'  => wp_create_nonce( Checkin_Actions::nonce_action( $operation, $ticket ) ),
			)
		);

		( new Role_Installer() )->provision();
		$operator = self::factory()->user->create(
			array(
				'role'         => 'sd_checkin_manager',
				'display_name' => 'Door Keeper',
			)
		);
		wp_set_current_user( $operator );

		$this->assertStringContainsString( 'message=checked_in', $run( 'check_in', $eva ) );
		$this->assertStringContainsString( 'error=duplicate', $run( 'check_in', $eva ) );
		$this->assertStringContainsString( 'error=unpaid', $run( 'check_in', $petr ) );
		$this->assertSame( 'Door Keeper', $store->search( $event, 'eva' )[0]['operator'] );
		$this->assertSame(
			array(
				'checked_in' => 1,
				'paid'       => 2,
			),
			$store->counts( $event )
		);

		$_GET = array(
			'event' => (string) $event,
			's'     => 'eva',
		); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		ob_start();
		( new Checkin_Screen( $this->events, $store, $this->clock ) )->render();
		$html = (string) ob_get_clean();
		$_GET = array();
		$this->assertStringContainsString( 'Checked in at', $html );
		$this->assertStringContainsString( 'Door Keeper', $html );
		$this->assertStringContainsString( 'value="undo"', $html );
		$this->assertStringContainsString( 'aria-label="Undo check-in: Eva Malá"', $html, 'The button names its ticket.' );

		$this->assertStringContainsString( 'message=undone', $run( 'undo', $eva ) );
		$this->assertSame( 0, $store->counts( $event )['checked_in'] );
		$this->assertSame( array( 'check_in', 'undo' ), $wpdb->get_col( $wpdb->prepare( 'SELECT action FROM %i WHERE order_item_id = %d ORDER BY id', $wpdb->prefix . 'sd_checkin_log', $eva ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$run( 'check_in', $eva );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$export = new Export_Actions( $this->events, new Wpdb_Order_Query( $wpdb ), new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() ), $store, $this->clock );
		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- An in-memory stream.
		$this->assertIsResource( $stream );
		$export->write(
			$export->prepare(
				array(
					'type'     => 'checkin',
					'event'    => (string) $event,
					'_wpnonce' => wp_create_nonce( Export_Actions::nonce_action( 'checkin', $event ) ),
				)
			),
			$stream
		);
		rewind( $stream );
		$csv = (string) stream_get_contents( $stream );
		$this->assertStringContainsString( 'Eva Malá;Jana Nováková;', $csv );
		$this->assertStringContainsString( ';Door Keeper', $csv );
		$this->assertStringContainsString( "'=HYPERLINK(", $csv, 'Formula cells are neutralised.' );

		$this->expect_throw(
			WPDieException::class,
			fn() => $actions->run(
				array(
					'operation' => 'undo',
					'ticket'    => (string) $eva,
					'event'     => (string) $event,
					'_wpnonce'  => wp_create_nonce( Checkin_Actions::nonce_action( 'check_in', $eva ) ),
				)
			),
			'A nonce of another operation.'
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );
		$this->expectException( WPDieException::class );
		$run( 'undo', $eva );
	}

	/**
	 * Tests the checkout route.
	 */
	public function test_checkout_rest(): void {
		$_SERVER['REMOTE_ADDR'] = self::CLIENT;
		delete_transient( 'sde_rl_' . md5( 'checkout|' . self::CLIENT ) );
		$controller = new Reservation_Controller( $this->service, $this->checkout, new Rate_Limiter() );
		$token      = $this->new_token();
		$this->service->add_seat( $token, 't2:1' );

		$invalid = $controller->checkout(
			$this->request(
				'POST',
				$token,
				array(
					'customer' => array( 'first_name' => 'Jana' ),
					'consent'  => true,
				)
			)
		);
		$this->assertSame( 422, $invalid->get_status() );
		$this->assertSame( array( 'last_name', 'required' ), array( $invalid->get_data()['data']['field'] ?? '', $invalid->get_data()['data']['error'] ?? '' ) );

		$body    = array(
			'customer'  => array(
				'first_name' => 'Jana',
				'last_name'  => 'Nováková',
				'email'      => 'jana@example.org',
				'phone'      => '+420 777 123 456',
			),
			'attendees' => array( 't2:1' => '<b>Eva</b>' ),
			'consent'   => true,
		);
		$created = $controller->checkout( $this->request( 'POST', $token, $body ) );
		$this->assertSame( 201, $created->get_status() );
		$this->assertSame( 'no-store', $created->get_headers()['Cache-Control'] ?? null );
		$this->assertSame( array( 'variable_symbol', 'status', 'total', 'due_at', 'payment' ), array_keys( (array) $created->get_data() ) );
		$this->assertSame( 35000, $created->get_data()['total']['amount'] ?? null );
		$this->assertNull( $created->get_data()['payment'], 'No account configured.' );
		$this->assertSame( 404, $controller->checkout( $this->request( 'POST', $token, $body ) )->get_status(), 'The reservation is used up.' );

		// With an account the buyer gets the payment details and the QR Platba code.
		update_option( WordPress_Payee_Settings::ACCOUNT_OPTION, '19-2000145399/0800' );
		$token = $this->new_token();
		$this->service->add_seat( $token, 't2:2' );
		$payment = $controller->checkout( $this->request( 'POST', $token, $body ) )->get_data()['payment'] ?? array();
		$this->assertSame( array( '19-2000145399/0800', 'CZ6508000000192000145399' ), array( $payment['account'] ?? '', $payment['iban'] ?? '' ) );
		$this->assertStringStartsWith( '<svg', $payment['qr_svg'] ?? '' );
		$this->assertStringNotContainsString( '<script', $payment['qr_svg'] ?? '' );
	}

	/**
	 * A valid customer.
	 */
	private function customer(): Customer {
		return new Customer( 'Jana', 'Nováková', 'jana@example.org', '+420 777 123 456' );
	}

	/**
	 * Tests that the plugin registers the routes.
	 */
	public function test_routes_are_registered(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- A fresh server runs rest_api_init again.
		$routes                    = rest_get_server()->get_routes( Rest_Api::NAMESPACE );

		foreach ( array( Reservation_Controller::CREATE_ROUTE, Reservation_Controller::CURRENT_ROUTE, Reservation_Controller::ITEMS_ROUTE, Reservation_Controller::ITEM_ROUTE, Reservation_Controller::CHECKOUT_ROUTE ) as $route ) {
			$this->assertArrayHasKey( '/' . Rest_Api::NAMESPACE . $route, $routes );
		}
	}

	/**
	 * A new reservation's token.
	 */
	private function new_token(): string {
		return $this->service->create( $this->event->value() )['token'];
	}

	/**
	 * A request with the token header and parameters.
	 *
	 * @param string               $method The method.
	 * @param string               $token  The token; '' for none.
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private function request( string $method, string $token, array $params = array() ): WP_REST_Request {
		$request = new WP_REST_Request( $method, '/' . Rest_Api::NAMESPACE . Reservation_Controller::CURRENT_ROUTE );

		if ( '' !== $token ) {
			$request->set_header( Reservation_Controller::HEADER, $token );
		}

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * Asserts that the work throws.
	 *
	 * @param class-string<Throwable> $expected The exception class.
	 * @param callable                $work     The work.
	 * @param string                  $message  The failure message.
	 */
	private function expect_throw( string $expected, callable $work, string $message = '' ): void {
		try {
			$work();
		} catch ( Throwable $exception ) {
			$this->assertInstanceOf( $expected, $exception, $message );

			return;
		}

		$this->fail( '' === $message ? $expected . ' was not thrown.' : $message );
	}

	/**
	 * Moves the event to a status.
	 *
	 * @param Event_Status $status The target status.
	 */
	private function status( Event_Status $status ): void {
		$this->event_service->change_status( $this->event, (int) $this->events->find( $this->event )?->version, $status );
	}
}

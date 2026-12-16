<?php
/**
 * Contains the Performance_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use SkautDance\Events\Admin\Checkin_Screen;
use SkautDance\Events\Admin\Export_Actions;
use SkautDance\Events\Admin\Orders_Screen;
use SkautDance\Events\Admin\Overview_Screen;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Order\Checkout_Service;
use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Application\Report\Event_Overview;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\Rest\Hall_Map_Json;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use WP_UnitTestCase;

/**
 * The SQL queries of the main paths do not grow with the size of the event (no N+1), and the public map of 300 seats
 * stays small (requirement 13, ADR-0040). Each path runs on an event of 3 tables and one of 30 tables of 10 seats;
 * every table but the last is sold as one order.
 *
 * @coversNothing
 */
final class Performance_Test extends WP_UnitTestCase {

	/**
	 * The most bytes of the public map JSON of 300 seats.
	 */
	private const MAX_MAP_BYTES = 150000;

	/**
	 * Paths whose work is one write per order or payment by nature; they are compared per order.
	 */
	private const PER_ORDER = array( 'import', 'matching', 'expiry' );

	/**
	 * Tests that no path makes more queries on the large event than on the small one.
	 */
	public function test_queries_do_not_grow_with_the_event(): void {
		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$small = $this->measure( 3 );
		$large = $this->measure( 30 );
		fwrite( STDERR, "\nQueries, 3 / 30 tables: " . wp_json_encode( $small ) . ' / ' . wp_json_encode( $large ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Recorded for the report.

		foreach ( $small as $path => $count ) {
			if ( 'map_bytes' !== $path ) {
				$this->assertLessThanOrEqual( $count, $large[ $path ], sprintf( '%s: %d queries for 3 tables, %d for 30.', $path, $count, $large[ $path ] ) );
			}
		}

		$this->assertLessThan( self::MAX_MAP_BYTES, $large['map_bytes'], 'The public map JSON of 300 seats.' );
	}

	/**
	 * Builds an event of the given number of tables, sells all tables but the last, and counts the queries of each
	 * path; per-order paths are divided by the number of orders.
	 *
	 * @param int $tables The tables of 10 seats.
	 *
	 * @return array<string, int> Queries per path; `map_bytes` is the size of the map JSON.
	 *
	 * @throws RuntimeException When the map is missing.
	 */
	private function measure( int $tables ): array {
		global $wpdb;

		$clock        = new Fixed_Clock( new DateTimeImmutable( '2026-12-11 10:00:00 UTC' ) );
		$templates    = new Wpdb_Hall_Template_Repository( $wpdb );
		$halls        = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$types        = new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() );
		$events       = new Wpdb_Event_Repository( $wpdb );
		$reservations = new Wpdb_Reservation_Repository( $wpdb, new Savepoint_Transaction() );
		$event_admin  = new Event_Service( $events, $clock );
		$event        = $event_admin->create( Event_Test::data( array( 'max_tickets' => 10 ) ) );
		$id           = $event->value();

		$template_service = new Hall_Template_Service( $templates, $clock );
		$template         = $template_service->create( 'Hall ' . $tables, '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( self::layout( $tables ) ) );
		( new Event_Hall_Service( $events, $templates, $halls, $clock ) )->assign( $event, 1, $template );

		$type_service = new Ticket_Type_Service( $events, $types, $halls, $clock );
		$type         = $type_service->create( $event, Ticket_Type_Test::data() )->value();
		$type_service->assign( $event, 2, array_fill_keys( array_map( static fn ( int $i ): string => 't' . $i, range( 1, $tables ) ), $type ) );

		foreach ( array( Event_Status::Preparing, Event_Status::Sales_Open ) as $status ) {
			$event_admin->change_status( $event, (int) $events->find( $event )?->version, $status );
		}

		$maps     = new Public_Hall_Map( $events, $halls, $types, $clock, $reservations );
		$service  = new Reservation_Service( $maps, $reservations, $types, $clock );
		$orders   = new Wpdb_Order_Repository( $wpdb, new Savepoint_Transaction(), new Wpdb_Email_Queue( $wpdb ) );
		$checkout = new Checkout_Service( $service, $maps, $types, $orders, $clock, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ) );
		$query    = new Wpdb_Order_Query( $wpdb );
		$door     = new Wpdb_Checkin_Store( $wpdb );
		$payments = new Wpdb_Payment_Repository( $wpdb, new Savepoint_Transaction() );
		$map      = static fn () => $maps->for_event( $id ) ?? throw new RuntimeException( 'No map.' );
		$placed   = array();
		$counts   = array();

		for ( $i = 1; $i < $tables; $i++ ) {
			$token = $service->create( $id )['token'];
			$service->add_table( $token, 't' . $i );
			$placed[] = $checkout->checkout( $token, new Customer( 'Jana', 'Nováková ' . $i, 'jana' . $i . '@example.org', '+420 777 123 456' ), array(), true );
		}

		$counts['map']          = self::queries( static fn () => Hall_Map_Json::hall( $map() ) );
		$counts['map_bytes']    = strlen( (string) wp_json_encode( Hall_Map_Json::hall( $map() ) ) );
		$counts['availability'] = self::queries( static fn () => Hall_Map_Json::availability( $map() ) );
		$token                  = $service->create( $id )['token'];
		$counts['hold']         = self::queries( static fn () => $service->add_table( $token, 't' . $tables ) );
		$counts['checkout']     = self::queries( static fn () => $checkout->checkout( $token, new Customer( 'Eva', 'Malá', 'eva@example.org', '+420 777 000 111' ), array(), true ) );

		$_GET               = array( 'event' => (string) $id ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		$counts['overview'] = self::queries( static fn () => self::render( array( new Overview_Screen( $events, new Event_Overview( $halls, $types, $reservations, $clock ), $query, $door, $clock ), 'render' ) ) );
		$counts['orders']   = self::queries( static fn () => self::render( array( new Orders_Screen( $query ), 'render' ) ) );
		$_GET['s']          = 'Nováková';
		$counts['checkin']  = self::queries( static fn () => self::render( array( new Checkin_Screen( $events, $door, $clock ), 'render' ) ) );
		$_GET               = array( 'order' => (string) $placed[0]->id ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		$counts['detail']   = self::queries( static fn () => self::render( array( new Orders_Screen( $query ), 'render' ) ) );
		$_GET               = array();

		$export = new Export_Actions( $events, $query, $payments, $door, $clock );

		foreach ( array( 'orders', 'tickets', 'customers', 'checkin' ) as $type_name ) {
			$job    = $export->prepare(
				array(
					'type'     => $type_name,
					'event'    => (string) $id,
					'_wpnonce' => wp_create_nonce( Export_Actions::nonce_action( $type_name, $id ) ),
				)
			);
			$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In memory.
			$this->assertIsResource( $stream );
			$counts[ 'export_' . $type_name ] = self::queries( static fn () => $export->write( $job, $stream ) );
		}

		// Half of the orders expire; the payments of all arrive afterwards.
		$csv = "Datum;Objem;VS;ID pohybu\n";

		foreach ( $placed as $n => $order ) {
			$csv .= '16.12.2026;' . $order->total->to_decimal() . ';' . $order->variable_symbol . ';' . $tables . '-' . $n . "\n";
		}

		$clock->now         = new DateTimeImmutable( '2027-06-01 10:00:00 UTC' );
		$counts['expiry']   = self::queries( static fn () => ( new Order_Service( $orders, $clock ) )->expire() );
		$statement          = ( new Statement_Parser() )->parse( $csv, Statement_Mapping::fio() );
		$counts['import']   = self::queries( static fn () => $payments->import( 'x' . $tables . '.csv', 'fio', 1, $statement, $clock->now() ) );
		$counts['matching'] = self::queries( static fn () => ( new Payment_Matcher( $payments, $orders, $clock ) )->match_pending() );

		foreach ( self::PER_ORDER as $path ) {
			$counts[ $path ] = (int) ceil( $counts[ $path ] / count( $placed ) );
		}

		return $counts;
	}

	/**
	 * The queries a callback makes.
	 *
	 * @param callable $callback The callback.
	 */
	private static function queries( callable $callback ): int {
		global $wpdb;

		$before = $wpdb->num_queries;
		$callback();

		return (int) $wpdb->num_queries - (int) $before;
	}

	/**
	 * Renders a screen and drops the output.
	 *
	 * @param callable $render The render method.
	 */
	private static function render( callable $render ): void {
		ob_start();
		$render();
		ob_end_clean();
	}

	/**
	 * A hall of rectangular tables of 10 seats in rows of 6.
	 *
	 * @param int $tables The tables.
	 *
	 * @return array<string, mixed>
	 */
	private static function layout( int $tables ): array {
		$objects = array();

		for ( $i = 1; $i <= $tables; $i++ ) {
			$objects[] = array(
				'id'     => 't' . $i,
				'type'   => 'table',
				'shape'  => 'rect',
				'number' => (string) $i,
				'seats'  => 10,
				'x'      => 50 + ( ( $i - 1 ) % 6 ) * 300,
				'y'      => 50 + intdiv( $i - 1, 6 ) * 250,
				'width'  => 200,
				'height' => 100,
			);
		}

		return array(
			'schema'  => 1,
			'width'   => 2000,
			'height'  => 1500,
			'grid'    => 50,
			'objects' => $objects,
		);
	}
}

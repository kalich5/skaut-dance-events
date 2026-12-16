<?php
/**
 * Contains the Load_Scenarios class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Load;

use DateTimeImmutable;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Infrastructure\Database\Wpdb_Transaction;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use Throwable;
use wpdb;

/**
 * The load scenarios: each prepares committed data, runs one step per parallel worker with the production wiring
 * (real transactions and locks), and checks the invariants afterwards (requirement 07, ADR-0041).
 */
final class Load_Scenarios {

	/**
	 * The scenarios, in the order they run.
	 */
	public const NAMES = array( 'same_seat' );

	/**
	 * The moment every process works at.
	 */
	private const NOW = '2026-12-11 10:00:00 UTC';

	/**
	 * The database.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * The clock.
	 *
	 * @var Fixed_Clock
	 */
	private Fixed_Clock $clock;

	/**
	 * Constructs the scenarios on the global database.
	 */
	public function __construct() {
		global $wpdb;

		$this->wpdb  = $wpdb;
		$this->clock = new Fixed_Clock( new DateTimeImmutable( self::NOW ) );
	}

	/**
	 * Prepares a scenario.
	 *
	 * @param string $scenario The scenario.
	 *
	 * @return array<string, mixed> The context the workers get.
	 */
	public function prepare( string $scenario ): array {
		return array(
			'scenario' => $scenario,
			'event'    => $this->event( 30 ),
		);
	}

	/**
	 * Runs the step of one worker.
	 *
	 * @param string               $scenario The scenario.
	 * @param array<string, mixed> $context  The context.
	 * @param int                  $index    The worker.
	 *
	 * @return string `ok`, a refusal code, or `error: …`.
	 */
	public function step( string $scenario, array $context, int $index ): string {
		unset( $index );
		$event = is_int( $context['event'] ?? null ) ? $context['event'] : 0;

		try {
			$service = $this->reservations();

			return match ( $scenario ) {
				'same_seat' => self::done( $service->add_seat( $service->create( $event )['token'], 't1:1' ) ),
				default     => 'error: unknown scenario',
			};
		} catch ( Seat_Taken ) {
			return 'seat_taken';
		} catch ( Invalid_Reservation $exception ) {
			return 'refused: ' . $exception->error_code;
		} catch ( Throwable $exception ) {
			return 'error: ' . get_class( $exception ) . ': ' . $exception->getMessage();
		}
	}

	/**
	 * Checks the invariants after a run.
	 *
	 * @param string               $scenario The scenario.
	 * @param array<string, mixed> $context  The context.
	 * @param list<string>         $outcomes The outcome of each worker.
	 *
	 * @return list<string> The broken invariants.
	 */
	public function check( string $scenario, array $context, array $outcomes ): array {
		$event    = is_int( $context['event'] ?? null ) ? $context['event'] : 0;
		$counts   = array_count_values( $outcomes );
		$problems = array();

		if ( 'same_seat' === $scenario ) {
			if ( 1 !== ( $counts['ok'] ?? 0 ) || count( $outcomes ) - 1 !== ( $counts['seat_taken'] ?? 0 ) ) {
				$problems[] = 'Expected one winner and the others seat_taken: ' . wp_json_encode( $counts );
			}

			$held = (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event_id = %d AND seat_key = %s', $this->table( 'seat_holds' ), $event, 't1:1' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared

			if ( 1 !== $held ) {
				$problems[] = "The seat is held {$held} times.";
			}
		}

		return $problems;
	}

	/**
	 * Creates an event of tables of 10 seats with sales open.
	 *
	 * @param int $tables The tables.
	 *
	 * @return int The event.
	 */
	private function event( int $tables ): int {
		$transaction = new Wpdb_Transaction( $this->wpdb );
		$templates   = new Wpdb_Hall_Template_Repository( $this->wpdb );
		$halls       = new Wpdb_Event_Hall_Repository( $this->wpdb, $transaction );
		$types       = new Wpdb_Ticket_Type_Repository( $this->wpdb, $transaction );
		$events      = new Wpdb_Event_Repository( $this->wpdb );
		$service     = new Event_Service( $events, $this->clock );
		$event       = $service->create( Event_Test::data( array( 'max_tickets' => 10 ) ) );

		$template_service = new Hall_Template_Service( $templates, $this->clock );
		$template         = $template_service->create( 'Load ' . $tables, '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( self::layout( $tables ) ) );
		( new Event_Hall_Service( $events, $templates, $halls, $this->clock ) )->assign( $event, 1, $template );

		$type_service = new Ticket_Type_Service( $events, $types, $halls, $this->clock );
		$type         = $type_service->create( $event, Ticket_Type_Test::data() )->value();
		$type_service->assign( $event, 2, array_fill_keys( array_map( static fn ( int $i ): string => 't' . $i, range( 1, $tables ) ), $type ) );

		foreach ( array( Event_Status::Preparing, Event_Status::Sales_Open ) as $status ) {
			$service->change_status( $event, (int) $events->find( $event )?->version, $status );
		}

		return $event->value();
	}

	/**
	 * The reservation service with the production wiring.
	 */
	private function reservations(): Reservation_Service {
		$transaction  = new Wpdb_Transaction( $this->wpdb );
		$types        = new Wpdb_Ticket_Type_Repository( $this->wpdb, $transaction );
		$reservations = new Wpdb_Reservation_Repository( $this->wpdb, $transaction );
		$maps         = new Public_Hall_Map( new Wpdb_Event_Repository( $this->wpdb ), new Wpdb_Event_Hall_Repository( $this->wpdb, $transaction ), $types, $this->clock, $reservations );

		return new Reservation_Service( $maps, $reservations, $types, $this->clock );
	}

	/**
	 * `ok` after a step that returned normally.
	 *
	 * @param mixed $result The result.
	 */
	private static function done( mixed $result ): string {
		unset( $result );

		return 'ok';
	}

	/**
	 * A site table name.
	 *
	 * @param string $name The table without prefixes.
	 */
	private function table( string $name ): string {
		return $this->wpdb->prefix . 'sd_' . $name;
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

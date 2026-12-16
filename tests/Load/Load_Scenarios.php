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
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Order\Checkout_Service;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Reservation\Seat_Taken;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Reservation\Invalid_Reservation;
use SkautDance\Events\Infrastructure\Database\Wpdb_Transaction;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use Throwable;
use wpdb;

/**
 * The load scenarios: each prepares committed data on its own event, runs one step per parallel worker with the
 * production wiring (real transactions and locks), and checks the invariants afterwards (requirement 07, ADR-0041).
 */
final class Load_Scenarios {

	/**
	 * The scenarios, in the order they run.
	 */
	public const NAMES = array( 'same_seat', 'same_table', 'checkout_vs_cleanup', 'full_sale', 'payments' );

	/**
	 * The tables of 10 seats of each event.
	 */
	private const TABLES = 30;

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
	 * @param int    $workers  The workers.
	 *
	 * @return array<string, mixed> The context the workers get.
	 */
	public function prepare( string $scenario, int $workers ): array {
		$event   = $this->event();
		$context = array( 'event' => $event );

		if ( 'checkout_vs_cleanup' === $scenario ) {
			$context['tokens'] = array_map( fn ( int $i ): string => $this->hold( $event, 't' . $i ), range( 1, (int) ceil( $workers / 2 ) ) );
		} elseif ( 'payments' === $scenario ) {
			$csv = "Datum;Objem;VS;ID pohybu\n";

			foreach ( range( 1, min( $workers, self::TABLES ) ) as $i ) {
				$order = $this->checkout()->checkout( $this->hold( $event, 't' . $i ), self::customer( $i ), array(), true );
				$csv  .= '16.12.2026;' . $order->total->to_decimal() . ';' . $order->variable_symbol . ';load-' . $event . '-' . $i . "\n";
			}

			$context['csv'] = $csv;
		}

		return $context;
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
		if ( ! in_array( $scenario, self::NAMES, true ) ) {
			return 'error: unknown scenario';
		}

		$event = is_int( $context['event'] ?? null ) ? $context['event'] : 0;

		try {
			match ( $scenario ) {
				'same_seat'           => $this->hold( $event, 't1:1' ),
				'same_table'          => $this->hold( $event, 0 === $index % 2 ? 't2' : 't2:' . ( $index % 10 + 1 ) ),
				'checkout_vs_cleanup' => $this->checkout_or_cleanup( $context, $index ),
				'full_sale'           => $this->buy_all( $event, $index ),
				default               => $this->import_and_match( is_string( $context['csv'] ?? null ) ? $context['csv'] : '', $index ),
			};

			return 'ok';
		} catch ( Seat_Taken ) {
			return 'seat_taken';
		} catch ( Not_Found ) {
			return 'not_found';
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
		$event  = is_int( $context['event'] ?? null ) ? $context['event'] : 0;
		$counts = array_count_values( $outcomes );

		return match ( $scenario ) {
			'same_seat'           => $this->check_seat( $event, $counts, count( $outcomes ) ),
			'same_table'          => $this->check_table( $event, $outcomes ),
			'checkout_vs_cleanup' => $this->check_cleanup( $event, $outcomes ),
			'full_sale'           => $this->check_sale( $event ),
			default               => $this->check_payments( $event ),
		};
	}

	/**
	 * One seat: exactly one winner.
	 *
	 * @param int                $event   The event.
	 * @param array<string, int> $counts  The outcomes counted.
	 * @param int                $workers The workers.
	 *
	 * @return list<string>
	 */
	private function check_seat( int $event, array $counts, int $workers ): array {
		$problems = array();

		if ( 1 !== ( $counts['ok'] ?? 0 ) || ( $counts['seat_taken'] ?? 0 ) !== $workers - 1 ) {
			$problems[] = 'Expected one winner and the others seat_taken: ' . wp_json_encode( $counts );
		}

		$held = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d AND seat_key = %s', 'seat_holds', $event, 't1:1' );

		if ( 1 !== $held ) {
			$problems[] = "The seat is held {$held} times.";
		}

		return $problems;
	}

	/**
	 * One table against its single seats: the table is held whole or not at all.
	 *
	 * @param int          $event    The event.
	 * @param list<string> $outcomes The outcomes; even workers took the table.
	 *
	 * @return list<string>
	 */
	private function check_table( int $event, array $outcomes ): array {
		$tables   = count( array_filter( $outcomes, static fn ( string $o, int $i ): bool => 0 === $i % 2 && 'ok' === $o, ARRAY_FILTER_USE_BOTH ) );
		$seats    = count( array_filter( $outcomes, static fn ( string $o, int $i ): bool => 1 === $i % 2 && 'ok' === $o, ARRAY_FILTER_USE_BOTH ) );
		$problems = array_values( array_map( static fn ( string $o ): string => "Unexpected outcome: {$o}", array_diff( $outcomes, array( 'ok', 'seat_taken' ) ) ) );

		$held  = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d AND seat_key LIKE %s', 'seat_holds', $event, 't2:%' );
		$items = $this->number( 'SELECT COUNT(DISTINCT item_id) FROM %i WHERE event_id = %d AND seat_key LIKE %s', 'seat_holds', $event, 't2:%' );

		if ( $tables > 1 || ( 1 === $tables && ( $seats > 0 || 10 !== $held || 1 !== $items ) ) || ( 0 === $tables && $held !== $seats ) ) {
			$problems[] = "Tables won {$tables}, seats won {$seats}, seats held {$held} by {$items} items.";
		}

		return $problems;
	}

	/**
	 * Checkout against the expiry cleanup: every table is sold whole or not at all, no hold is orphaned.
	 *
	 * @param int          $event    The event.
	 * @param list<string> $outcomes The outcomes; even workers checked out, odd ones cleaned up.
	 *
	 * @return list<string>
	 */
	private function check_cleanup( int $event, array $outcomes ): array {
		$problems = array();
		$sold     = 0;

		foreach ( $outcomes as $i => $outcome ) {
			if ( ! in_array( $outcome, 0 === $i % 2 ? array( 'ok', 'not_found' ) : array( 'ok' ), true ) ) {
				$problems[] = "Worker {$i}: {$outcome}";
			}

			$sold += 0 === $i % 2 && 'ok' === $outcome ? 1 : 0;
		}

		$partial = $this->number( 'SELECT COUNT(*) FROM ( SELECT order_id FROM %i WHERE event_id = %d GROUP BY order_id HAVING COUNT(*) <> 10 ) partial', 'sold_seats', $event );
		$orders  = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', 'orders', $event );
		$orphans = $this->number( 'SELECT COUNT(*) FROM %i h LEFT JOIN %i i ON i.id = h.item_id WHERE h.event_id = %d AND i.id IS NULL', 'seat_holds', $this->table( 'reservation_items' ), $event );

		if ( 0 !== $partial || $orders !== $sold || 0 !== $orphans ) {
			$problems[] = "Orders {$orders} for {$sold} checkouts, partial orders {$partial}, orphaned holds {$orphans}.";
		}

		return $problems;
	}

	/**
	 * The whole event sold in parallel: 300 seats in 30 orders, nothing twice.
	 *
	 * @param int $event The event.
	 *
	 * @return list<string>
	 */
	private function check_sale( int $event ): array {
		$sold    = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', 'sold_seats', $event );
		$orders  = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', 'orders', $event );
		$symbols = $this->number( 'SELECT COUNT(DISTINCT variable_symbol) FROM %i WHERE event_id = %d', 'orders', $event );
		$totals  = $this->number( 'SELECT COUNT(DISTINCT total_amount) FROM %i WHERE event_id = %d', 'orders', $event );

		return 10 * self::TABLES === $sold && self::TABLES === $orders && $orders === $symbols && 1 === $totals ? array() : array( "Sold seats {$sold}, orders {$orders}, symbols {$symbols}, distinct totals {$totals}." );
	}

	/**
	 * Parallel import and matching: each payment stored once, each order paid once with one history line and email.
	 *
	 * @param int $event The event.
	 *
	 * @return list<string>
	 */
	private function check_payments( int $event ): array {
		$orders   = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d', 'orders', $event );
		$paid     = $this->number( 'SELECT COUNT(*) FROM %i WHERE event_id = %d AND status = %s', 'orders', $event, 'paid' );
		$stored   = $this->number( 'SELECT COUNT(*) FROM %i WHERE bank_tx_id LIKE %s', 'payments', 'load-' . $event . '-%' );
		$matched  = $this->number( 'SELECT COUNT(*) FROM %i WHERE bank_tx_id LIKE %s AND status = %s', 'payments', 'load-' . $event . '-%', 'matched' );
		$history  = $this->number( 'SELECT COUNT(*) FROM %i h JOIN %i o ON o.id = h.order_id WHERE o.event_id = %d AND h.to_status = %s', 'order_history', $this->table( 'orders' ), $event, 'paid' );
		$emails   = $this->number( 'SELECT COUNT(*) FROM %i q JOIN %i o ON o.id = q.order_id WHERE o.event_id = %d AND q.type = %s', 'email_queue', $this->table( 'orders' ), $event, 'paid' );
		$expected = array( $orders, $orders, $orders, $orders, $orders );

		return array( $paid, $stored, $matched, $history, $emails ) === $expected ? array() : array( "Orders {$orders}: paid {$paid}, payments stored {$stored}, matched {$matched}, paid history lines {$history}, paid emails {$emails}." );
	}

	/**
	 * Checks out a prepared reservation (even workers) or runs the cleanup 16 minutes later (odd workers).
	 *
	 * @param array<string, mixed> $context The context.
	 * @param int                  $index   The worker.
	 */
	private function checkout_or_cleanup( array $context, int $index ): void {
		$tokens = is_array( $context['tokens'] ?? null ) ? $context['tokens'] : array();

		if ( 1 === $index % 2 ) {
			$clock = new Fixed_Clock( $this->clock->now()->modify( '+16 minutes' ) );
			( new Reservation_Cleanup( new Wpdb_Reservation_Repository( $this->wpdb, new Wpdb_Transaction( $this->wpdb ) ), $clock ) )->run();

			return;
		}

		$this->checkout()->checkout( (string) ( $tokens[ intdiv( $index, 2 ) ] ?? '' ), self::customer( $index ), array(), true );
	}

	/**
	 * Tries to buy every table, starting at its own offset; tables taken meanwhile are skipped.
	 *
	 * @param int $event The event.
	 * @param int $index The worker.
	 */
	private function buy_all( int $event, int $index ): void {
		$checkout = $this->checkout();

		for ( $k = 0; $k < self::TABLES; $k++ ) {
			$table = 't' . ( ( $index + $k ) % self::TABLES + 1 );

			try {
				$checkout->checkout( $this->hold( $event, $table ), self::customer( $index * 100 + $k ), array(), true );
			} catch ( Seat_Taken ) {
				continue;
			}
		}
	}

	/**
	 * Imports the statement and matches the payments.
	 *
	 * @param string $csv   The statement.
	 * @param int    $index The worker.
	 */
	private function import_and_match( string $csv, int $index ): void {
		$transaction = new Wpdb_Transaction( $this->wpdb );
		$payments    = new Wpdb_Payment_Repository( $this->wpdb, $transaction );
		$payments->import( 'load-' . $index . '.csv', 'fio', 0, ( new Statement_Parser() )->parse( $csv, Statement_Mapping::fio() ), $this->clock->now() );
		( new Payment_Matcher( $payments, $this->orders(), $this->clock ) )->match_pending();
	}

	/**
	 * Holds a seat (`t1:1`) or a whole table (`t1`) in a new reservation.
	 *
	 * @param int    $event The event.
	 * @param string $place The seat or table.
	 *
	 * @return string The reservation token.
	 */
	private function hold( int $event, string $place ): string {
		$service = $this->reservations();
		$token   = $service->create( $event )['token'];
		str_contains( $place, ':' ) ? $service->add_seat( $token, $place ) : $service->add_table( $token, $place );

		return $token;
	}

	/**
	 * Creates an event of tables of 10 seats with sales open.
	 *
	 * @return int The event.
	 */
	private function event(): int {
		$transaction = new Wpdb_Transaction( $this->wpdb );
		$templates   = new Wpdb_Hall_Template_Repository( $this->wpdb );
		$halls       = new Wpdb_Event_Hall_Repository( $this->wpdb, $transaction );
		$types       = new Wpdb_Ticket_Type_Repository( $this->wpdb, $transaction );
		$events      = new Wpdb_Event_Repository( $this->wpdb );
		$service     = new Event_Service( $events, $this->clock );
		$event       = $service->create( Event_Test::data( array( 'max_tickets' => 10 ) ) );

		$template_service = new Hall_Template_Service( $templates, $this->clock );
		$template         = $template_service->create( 'Load', '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( self::layout() ) );
		( new Event_Hall_Service( $events, $templates, $halls, $this->clock ) )->assign( $event, 1, $template );

		$type_service = new Ticket_Type_Service( $events, $types, $halls, $this->clock );
		$type         = $type_service->create( $event, Ticket_Type_Test::data() )->value();
		$type_service->assign( $event, 2, array_fill_keys( array_map( static fn ( int $i ): string => 't' . $i, range( 1, self::TABLES ) ), $type ) );

		foreach ( array( Event_Status::Preparing, Event_Status::Sales_Open ) as $status ) {
			$service->change_status( $event, (int) $events->find( $event )?->version, $status );
		}

		return $event->value();
	}

	/**
	 * The reservation service with the production wiring.
	 */
	private function reservations(): Reservation_Service {
		return new Reservation_Service( $this->maps(), $this->reservation_repository(), $this->types(), $this->clock );
	}

	/**
	 * The checkout with the production wiring.
	 */
	private function checkout(): Checkout_Service {
		return new Checkout_Service( $this->reservations(), $this->maps(), $this->types(), $this->orders(), $this->clock, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ) );
	}

	/**
	 * The order repository.
	 */
	private function orders(): Wpdb_Order_Repository {
		return new Wpdb_Order_Repository( $this->wpdb, new Wpdb_Transaction( $this->wpdb ), new Wpdb_Email_Queue( $this->wpdb ) );
	}

	/**
	 * The public hall map.
	 */
	private function maps(): Public_Hall_Map {
		return new Public_Hall_Map( new Wpdb_Event_Repository( $this->wpdb ), new Wpdb_Event_Hall_Repository( $this->wpdb, new Wpdb_Transaction( $this->wpdb ) ), $this->types(), $this->clock, $this->reservation_repository() );
	}

	/**
	 * The ticket types.
	 */
	private function types(): Wpdb_Ticket_Type_Repository {
		return new Wpdb_Ticket_Type_Repository( $this->wpdb, new Wpdb_Transaction( $this->wpdb ) );
	}

	/**
	 * The reservation repository.
	 */
	private function reservation_repository(): Wpdb_Reservation_Repository {
		return new Wpdb_Reservation_Repository( $this->wpdb, new Wpdb_Transaction( $this->wpdb ) );
	}

	/**
	 * A buyer.
	 *
	 * @param int $n A number that makes the buyer unique.
	 */
	private static function customer( int $n ): Customer {
		return new Customer( 'Load', 'Buyer ' . $n, 'load' . $n . '@example.org', '+420 777 000 000' );
	}

	/**
	 * A number from the database.
	 *
	 * @param literal-string $sql   The query; `%i` first is the table.
	 * @param string         $table The table without prefixes.
	 * @param int|string     ...$args The other values.
	 */
	private function number( string $sql, string $table, int|string ...$args ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Test check; prepared.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( $sql, $this->table( $table ), ...$args ) ?? '' );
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
	 * @return array<string, mixed>
	 */
	private static function layout(): array {
		$objects = array();

		for ( $i = 1; $i <= self::TABLES; $i++ ) {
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

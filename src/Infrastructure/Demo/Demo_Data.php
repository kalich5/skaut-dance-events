<?php
/**
 * Contains the Demo_Data class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\Demo;

use DateTimeImmutable;
use RuntimeException;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Clock;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Order\Checkout_Service;
use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Mapping;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Data;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;
use SkautDance\Events\Infrastructure\Database\Transaction;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use wpdb;

/**
 * Builds and removes a demo event of the current site through the production services (phase 36, ADR-0043):
 * a hall, an event in sales, ticket types, orders in every state, imported payments and check-ins. Everything is
 * named `[DEMO]`, buyers use `example.org`, and every email of a demo order is marked skipped.
 */
final class Demo_Data {

	/**
	 * The option with the IDs of the demo records.
	 */
	public const OPTION = 'skaut_dance_events_demo';

	/**
	 * The prefix of demo names.
	 */
	public const PREFIX = '[DEMO] ';

	/**
	 * The tables of 8 seats.
	 */
	private const TABLES = 8;

	/**
	 * Constructs the demo.
	 *
	 * @param wpdb        $wpdb        The database.
	 * @param Transaction $transaction The transaction of the repositories and the removal.
	 * @param Clock       $clock       The current time.
	 */
	public function __construct( private readonly wpdb $wpdb, private readonly Transaction $transaction, private readonly Clock $clock ) {}

	/**
	 * Whether this site has a demo.
	 */
	public function exists(): bool {
		return is_array( get_option( self::OPTION ) );
	}

	/**
	 * Creates the demo.
	 *
	 * @param int $user The user it is created for (operator of payments and check-ins).
	 *
	 * @return array<string, int> What was created.
	 *
	 * @throws RuntimeException If the site already has a demo.
	 */
	public function create( int $user ): array {
		if ( $this->exists() ) {
			throw new RuntimeException( 'This site already has demo data. Delete it first.' );
		}

		$now  = $this->clock->now();
		$past = self::clock( $now->modify( '-7 days' ) );
		$ids  = $this->event( $past, $now );
		// Stored at once, so that `delete` also removes a demo whose creation failed half-way.
		update_option( self::OPTION, $ids, false );

		// Bought a week ago: two paid by bank transfer, one in cash, one overdue, one cancelled.
		$early = array(
			$this->buy( $past, $ids['event'], array( 't1' ), 1 ),
			$this->buy( $past, $ids['event'], array( 't2:1', 't2:2' ), 2 ),
			$this->buy( $past, $ids['event'], array( 't2:3' ), 3 ),
			$this->buy( $past, $ids['event'], array( 't3:1', 't3:2' ), 4 ),
			$this->buy( $past, $ids['event'], array( 't3:3' ), 5 ),
		);
		// Bought today and waiting for payment.
		$recent = array(
			$this->buy( $this->clock, $ids['event'], array( 't4:1', 't4:2' ), 6 ),
			$this->buy( $this->clock, $ids['event'], array( 't7:1' ), 7 ),
			$this->buy( $this->clock, $ids['event'], array( 'standing:' . $ids['standing'] ), 8 ),
		);

		$orders = new Order_Service( $this->orders(), $this->clock );
		$orders->mark_paid( $early[2]->id, $this->version( $early[2]->id ), $user, 'Zaplaceno hotově (demo).' );
		$orders->cancel( $early[4]->id, $this->version( $early[4]->id ), $user, 'Zrušeno na žádost kupujícího (demo).' );
		$orders->expire();

		$ids['batch'] = $this->payments( $user, array( $early[0], $early[1] ), $recent[0] );

		$checkin = new Checkin_Service( new Wpdb_Checkin_Store( $this->wpdb ), $this->clock );

		foreach ( $this->items( $early[0]->id, 3 ) as $item ) {
			$checkin->check_in( $item, $ids['event'], $user );
		}

		$this->skip_emails( $ids['event'] );
		update_option( self::OPTION, $ids, false );

		return array(
			'event'  => $ids['event'],
			'orders' => count( $early ) + count( $recent ),
		);
	}

	/**
	 * Removes the demo records, and only them, in one transaction.
	 *
	 * @return bool Whether there was a demo.
	 */
	public function delete(): bool {
		$ids = get_option( self::OPTION );

		if ( ! is_array( $ids ) ) {
			return false;
		}

		$event    = (int) ( $ids['event'] ?? 0 );
		$template = (int) ( $ids['template'] ?? 0 );
		$batch    = (int) ( $ids['batch'] ?? 0 );

		$this->transaction->run(
			function () use ( $event, $template, $batch ): void {
				foreach ( array( 'order_history', 'email_queue' ) as $table ) {
					$this->query( 'DELETE x FROM %i x JOIN %i o ON o.id = x.order_id WHERE o.event_id = %d', $table, $this->table( 'orders' ), $event );
				}

				$this->query( 'DELETE l FROM %i l JOIN %i i ON i.id = l.order_item_id WHERE i.event_id = %d', 'checkin_log', $this->table( 'order_items' ), $event );

				foreach ( array( 'checkins', 'sold_seats', 'order_items', 'orders', 'reservation_items', 'seat_holds', 'reservations', 'ticket_types', 'event_seats', 'event_halls' ) as $table ) {
					$this->query( 'DELETE FROM %i WHERE event_id = %d', $table, $event );
				}

				$this->query( 'DELETE FROM %i WHERE batch_id = %d', 'payments', $batch );
				$this->query( 'DELETE FROM %i WHERE id = %d', 'payment_batches', $batch );
				$this->query( 'DELETE FROM %i WHERE id = %d', 'events', $event );
				$this->query( 'DELETE FROM %i WHERE id = %d', 'hall_templates', $template );
			}
		);
		delete_option( self::OPTION );

		return true;
	}

	/**
	 * Creates the hall template, the event in sales and its ticket types.
	 *
	 * @param Clock             $past The clock a week ago.
	 * @param DateTimeImmutable $now  Now.
	 *
	 * @return array<string, int> The template, event and standing ticket type IDs.
	 */
	private function event( Clock $past, DateTimeImmutable $now ): array {
		$events    = new Wpdb_Event_Repository( $this->wpdb );
		$templates = new Wpdb_Hall_Template_Repository( $this->wpdb );
		$halls     = new Wpdb_Event_Hall_Repository( $this->wpdb, $this->transaction );
		$types     = new Wpdb_Ticket_Type_Repository( $this->wpdb, $this->transaction );

		$template_service = new Hall_Template_Service( $templates, $past );
		$template         = $template_service->create( self::PREFIX . 'Sokolovna', 'Ukázkový sál s osmi stoly.', 1300, 700 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( self::layout() ) );

		$start   = $now->modify( '+60 days' )->setTime( 19, 0 );
		$service = new Event_Service( $events, $past );
		$event   = $service->create( new Event_Data( self::PREFIX . 'Skautský ples', 'Sokolovna', 'Ukázková data – smažte příkazem wp skaut-dance-events demo delete.', $start, $start->modify( '+7 hours' ), null, null, false, 10 ) );
		( new Event_Hall_Service( $events, $templates, $halls, $past ) )->assign( $event, $this->event_version( $event ), $template );

		$type_service = new Ticket_Type_Service( $events, $types, $halls, $past );
		$adult        = $type_service->create( $event, self::type( 'Vstupenka', Ticket_Kind::Seated, 450, 3200, null ) )->value();
		$student      = $type_service->create( $event, self::type( 'Studentská vstupenka', Ticket_Kind::Seated, 300, null, null ) )->value();
		$standing     = $type_service->create( $event, self::type( 'Na stání', Ticket_Kind::Standing, 250, null, 50 ) )->value();
		$assignment   = array();

		for ( $i = 1; $i <= self::TABLES; $i++ ) {
			$assignment[ 't' . $i ] = $i <= 6 ? $adult : $student;
		}

		$type_service->assign( $event, $this->event_version( $event ), $assignment );

		foreach ( array( Event_Status::Preparing, Event_Status::Sales_Open ) as $status ) {
			$service->change_status( $event, $this->event_version( $event ), $status );
		}

		return array(
			'template' => $template->value(),
			'event'    => $event->value(),
			'standing' => $standing,
		);
	}

	/**
	 * Reserves places and checks out.
	 *
	 * @param Clock        $clock  The time of the purchase.
	 * @param int          $event  The event.
	 * @param list<string> $places Seats (`t1:1`), tables (`t1`) or two standing tickets (`standing:<type>`).
	 * @param int          $buyer  The buyer number.
	 */
	private function buy( Clock $clock, int $event, array $places, int $buyer ): Placed_Order {
		$types        = new Wpdb_Ticket_Type_Repository( $this->wpdb, $this->transaction );
		$reservations = new Wpdb_Reservation_Repository( $this->wpdb, $this->transaction );
		$map          = new Public_Hall_Map( new Wpdb_Event_Repository( $this->wpdb ), new Wpdb_Event_Hall_Repository( $this->wpdb, $this->transaction ), $types, $clock, $reservations );
		$service      = new Reservation_Service( $map, $reservations, $types, $clock );
		$token        = $service->create( $event )['token'];

		foreach ( $places as $place ) {
			if ( str_starts_with( $place, 'standing:' ) ) {
				$service->add_standing( $token, (int) substr( $place, 9 ), 2 );
			} elseif ( str_contains( $place, ':' ) ) {
				$service->add_seat( $token, $place );
			} else {
				$service->add_table( $token, $place );
			}
		}

		$checkout = new Checkout_Service( $service, $map, $types, $this->orders(), $clock, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ) );

		return $checkout->checkout( $token, self::customer( $buyer ), array(), true );
	}

	/**
	 * Imports a statement: the paid orders in full, an unknown variable symbol and a partial payment, then matches it.
	 *
	 * @param int                $user    The importing user.
	 * @param list<Placed_Order> $paid    Orders paid in full.
	 * @param Placed_Order       $partial An order paid in part.
	 *
	 * @return int The import batch.
	 */
	private function payments( int $user, array $paid, Placed_Order $partial ): int {
		$date = $this->clock->now()->format( 'd.m.Y' );
		$csv  = "ID pohybu;Datum;Objem;Měna;VS;Protiúčet;Kód banky;Zpráva pro příjemce\n";

		foreach ( $paid as $i => $order ) {
			$csv .= 'demo-' . $order->variable_symbol . '-' . $i . ';' . $date . ';' . $order->total->to_decimal() . ';CZK;' . $order->variable_symbol . ";123456789;0300;Ples\n";
		}

		$csv .= 'demo-unknown-' . $partial->variable_symbol . ';' . $date . ";350.00;CZK;1234567890;987654321;0100;Neznámá platba\n";
		$csv .= 'demo-partial-' . $partial->variable_symbol . ';' . $date . ';100.00;CZK;' . $partial->variable_symbol . ";555555555;0800;Záloha\n";

		$bank   = new Wpdb_Payment_Repository( $this->wpdb, $this->transaction );
		$result = $bank->import( 'demo.csv', 'fio', $user, ( new Statement_Parser() )->parse( $csv, Statement_Mapping::fio() ), $this->clock->now() );
		( new Payment_Matcher( $bank, $this->orders(), $this->clock ) )->match_pending();

		return (int) $result['batch'];
	}

	/**
	 * Marks every email of the demo orders as skipped, including those queued later (reminders, overdue).
	 *
	 * @param int $event The demo event.
	 */
	private function skip_emails( int $event ): void {
		$now = gmdate( 'Y-m-d H:i:s' );

		foreach ( Email_Type::cases() as $type ) {
			$this->query( 'INSERT INTO %i (order_id, type, status, attempts, next_attempt_at, created_at) SELECT o.id, %s, %s, 0, %s, %s FROM %i o WHERE o.event_id = %d ON DUPLICATE KEY UPDATE status = %s', 'email_queue', $type->value, 'skipped', $now, $now, $this->table( 'orders' ), $event, 'skipped' );
		}
	}

	/**
	 * The first item IDs of an order.
	 *
	 * @param int $order The order.
	 * @param int $limit At most this many.
	 *
	 * @return list<int>
	 */
	private function items( int $order, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline.
		$ids = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT id FROM %i WHERE order_id = %d ORDER BY id LIMIT %d', $this->table( 'order_items' ), $order, $limit ) ?? '' );

		return array_map( 'intval', $ids );
	}

	/**
	 * The stored version of an order.
	 *
	 * @param int $order The order.
	 */
	private function version( int $order ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; prepared inline.
		return (int) $this->wpdb->get_var( $this->wpdb->prepare( 'SELECT version FROM %i WHERE id = %d', $this->table( 'orders' ), $order ) ?? '' );
	}

	/**
	 * The stored version of an event.
	 *
	 * @param Event_Id $event The event.
	 */
	private function event_version( Event_Id $event ): int {
		return (int) ( new Wpdb_Event_Repository( $this->wpdb ) )->find( $event )?->version;
	}

	/**
	 * The order repository with its email queue.
	 */
	private function orders(): Wpdb_Order_Repository {
		return new Wpdb_Order_Repository( $this->wpdb, $this->transaction, new Wpdb_Email_Queue( $this->wpdb ) );
	}

	/**
	 * Runs a statement whose first `%i` is a table without prefixes.
	 *
	 * @param literal-string $sql   The statement.
	 * @param string         $table The table without prefixes.
	 * @param int|string     ...$args The other values.
	 */
	private function query( string $sql, string $table, int|string ...$args ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; prepared.
		$this->wpdb->query( $this->wpdb->prepare( $sql, $this->table( $table ), ...$args ) ?? '' );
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
	 * A clock stopped at a time.
	 *
	 * @param DateTimeImmutable $time The time.
	 */
	private static function clock( DateTimeImmutable $time ): Clock {
		return new class( $time ) implements Clock {
			/**
			 * Constructs the clock.
			 *
			 * @param DateTimeImmutable $time The time.
			 */
			public function __construct( private readonly DateTimeImmutable $time ) {}

			/**
			 * The time.
			 */
			public function now(): DateTimeImmutable {
				return $this->time;
			}
		};
	}

	/**
	 * A ticket type sold with the event.
	 *
	 * @param string      $name     The name.
	 * @param Ticket_Kind $kind     The kind.
	 * @param int         $price    The price in whole CZK.
	 * @param int|null    $table    The whole-table price in whole CZK.
	 * @param int|null    $capacity The capacity of a standing type.
	 */
	private static function type( string $name, Ticket_Kind $kind, int $price, ?int $table, ?int $capacity ): Ticket_Type_Data {
		$czk = static fn ( int $crowns ): Money => new Money( $crowns * 100, Currency::czk() );

		return new Ticket_Type_Data( $name, '', $kind, $czk( $price ), null === $table ? null : $czk( $table ), $capacity, null, null, Ticket_Visibility::Public, true );
	}

	/**
	 * A fictional buyer.
	 *
	 * @param int $n The buyer number.
	 */
	private static function customer( int $n ): Customer {
		$names = array( 'Jana Nováková', 'Petr Svoboda', 'Eva Dvořáková', 'Tomáš Černý', 'Lucie Procházková', 'Martin Kučera', 'Klára Veselá', 'Jakub Horák' );
		$name  = explode( ' ', $names[ ( $n - 1 ) % count( $names ) ] );

		return new Customer( $name[0], $name[1], 'demo' . $n . '@example.org', '+420 777 000 00' . $n );
	}

	/**
	 * Eight tables of eight seats in two rows.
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
				'seats'  => 8,
				'x'      => 50 + ( ( $i - 1 ) % 4 ) * 300,
				'y'      => 100 + intdiv( $i - 1, 4 ) * 300,
				'width'  => 200,
				'height' => 100,
			);
		}

		return array(
			'schema'  => 1,
			'width'   => 1300,
			'height'  => 700,
			'grid'    => 50,
			'objects' => $objects,
		);
	}
}

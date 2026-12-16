<?php
/**
 * Tests of the check-in rules.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Checkin;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Checkin\Checkin_Store;
use SkautDance\Events\Application\Checkin\Invalid_Checkin;
use SkautDance\Events\Application\Checkin\Ticket_Code;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;

/**
 * Tests the check-in rules (ADR-0035).
 *
 * @covers \SkautDance\Events\Application\Checkin\Checkin_Service
 * @covers \SkautDance\Events\Application\Checkin\Invalid_Checkin
 * @covers \SkautDance\Events\Application\Checkin\Ticket_Code
 */
final class Checkin_Service_Test extends TestCase implements Checkin_Store {

	/**
	 * Ticket => [event, order status].
	 *
	 * @var array<int, array{event_id: int, order_status: string}>
	 */
	private array $tickets = array(
		1 => array(
			'event_id'     => 5,
			'order_status' => 'paid',
		),
		2 => array(
			'event_id'     => 5,
			'order_status' => 'pending_payment',
		),
		3 => array(
			'event_id'     => 5,
			'order_status' => 'cancelled',
		),
	);

	/**
	 * Ticket => operator of the check-in.
	 *
	 * @var array<int, int>
	 */
	private array $checkins = array();

	/**
	 * The log lines.
	 *
	 * @var list<string>
	 */
	private array $log = array();

	/**
	 * Tests checking in, refusals and undo.
	 */
	public function test_rules(): void {
		$service = new Checkin_Service( $this, new Fixed_Clock( new DateTimeImmutable( '2027-03-01 19:00 UTC' ) ) );

		$service->check_in( 1, 5, 7 );
		$this->assertSame( array( 1 => 7 ), $this->checkins );
		$this->assertSame( 'duplicate', $this->error( fn () => $service->check_in( 1, 5, 8 ) ) );
		$this->assertSame( array( 1 => 7 ), $this->checkins, 'The first check-in stays.' );
		$this->assertSame( 'unpaid', $this->error( fn () => $service->check_in( 2, 5, 7 ) ) );
		$this->assertSame( 'unpaid', $this->error( fn () => $service->check_in( 3, 5, 7 ) ) );
		$this->assertSame( 'not_found', $this->error( fn () => $service->check_in( 1, 6, 7 ) ), 'A ticket of another event.' );
		$this->assertSame( 'not_found', $this->error( fn () => $service->check_in( 9, 5, 7 ) ) );

		$service->undo( 1, 5, 8 );
		$this->assertSame( array(), $this->checkins );
		$this->assertSame( 'not_checked_in', $this->error( fn () => $service->undo( 1, 5, 8 ) ) );
		$this->assertSame( array( '1:check_in:7', '1:undo:8' ), $this->log );
	}

	/**
	 * Tests reading scanned order codes and what the door does with the order (ADR-0047).
	 */
	public function test_scan(): void {
		$codes = new Ticket_Code( 'secret', 1 );

		$this->assertSame(
			array(
				'result' => 'order',
				'order'  => 12,
			),
			Checkin_Service::scan( $codes, $codes->encode( 5, 12 ), 5 )
		);
		$this->assertSame( 'other_event', Checkin_Service::scan( $codes, $codes->encode( 6, 12 ), 5 )['result'] );
		$this->assertSame(
			array(
				'result' => 'invalid',
				'order'  => 0,
			),
			Checkin_Service::scan( $codes, ( new Ticket_Code( 'other', 1 ) )->encode( 5, 12 ), 5 )
		);

		$in   = array(
			'status'        => 'paid',
			'checked_in_at' => '2027-03-01 19:00:00',
		);
		$out  = array(
			'status'        => 'paid',
			'checked_in_at' => null,
		);
		$owed = array(
			'status'        => 'overdue',
			'checked_in_at' => null,
		);
		$this->assertSame( 'ready', Checkin_Service::order_result( array( $in, $out ) ) );
		$this->assertSame( 'duplicate', Checkin_Service::order_result( array( $in, $in ) ) );
		$this->assertSame( 'unpaid', Checkin_Service::order_result( array( $owed ) ) );
		$this->assertSame( 'invalid', Checkin_Service::order_result( array() ), 'No tickets at this event.' );
	}

	/**
	 * The ticket.
	 *
	 * @param int $item_id The ticket.
	 *
	 * @return array{event_id: int, order_status: string}|null
	 */
	public function ticket( int $item_id ): ?array {
		return $this->tickets[ $item_id ] ?? null;
	}

	/**
	 * Adds a check-in.
	 *
	 * @param int               $item_id  The ticket.
	 * @param int               $event_id The event.
	 * @param int               $operator The user.
	 * @param DateTimeImmutable $now      The time.
	 */
	public function add( int $item_id, int $event_id, int $operator, DateTimeImmutable $now ): bool {
		if ( isset( $this->checkins[ $item_id ] ) ) {
			return false;
		}

		$this->checkins[ $item_id ] = $operator;

		return true;
	}

	/**
	 * Removes a check-in.
	 *
	 * @param int $item_id The ticket.
	 */
	public function remove( int $item_id ): bool {
		$had = isset( $this->checkins[ $item_id ] );
		unset( $this->checkins[ $item_id ] );

		return $had;
	}

	/**
	 * Logs.
	 *
	 * @param int               $item_id  The ticket.
	 * @param string            $action   The action.
	 * @param int               $operator The user.
	 * @param DateTimeImmutable $now      The time.
	 */
	public function log( int $item_id, string $action, int $operator, DateTimeImmutable $now ): void {
		$this->log[] = $item_id . ':' . $action . ':' . $operator;
	}

	/**
	 * The error code of an action.
	 *
	 * @param callable(): void $action The action.
	 */
	private function error( callable $action ): string {
		try {
			$action();
		} catch ( Invalid_Checkin $exception ) {
			return $exception->error_code;
		}

		return '';
	}
}

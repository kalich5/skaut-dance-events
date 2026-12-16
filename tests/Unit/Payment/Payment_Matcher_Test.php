<?php
/**
 * Contains the Payment_Matcher_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Payment;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Order\Order_Change;
use SkautDance\Events\Application\Payment\Invalid_Payment_Action;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Order\In_Memory_Order_Repository;

/**
 * Tests automatic matching and the manual actions (ADR-0007, ADR-0029).
 *
 * @covers \SkautDance\Events\Application\Payment\Payment_Matcher
 * @covers \SkautDance\Events\Application\Payment\Stored_Payment
 * @covers \SkautDance\Events\Application\Payment\Payable_Order
 * @covers \SkautDance\Events\Application\Payment\Invalid_Payment_Action
 */
final class Payment_Matcher_Test extends TestCase {

	/**
	 * The orders.
	 *
	 * @var In_Memory_Order_Repository
	 */
	private In_Memory_Order_Repository $orders;

	/**
	 * The payments.
	 *
	 * @var In_Memory_Payment_Ledger
	 */
	private In_Memory_Payment_Ledger $ledger;

	/**
	 * The matcher.
	 *
	 * @var Payment_Matcher
	 */
	private Payment_Matcher $matcher;

	/**
	 * Sets up orders 1–5 with symbols 101–105 and a total of 350 CZK.
	 */
	protected function setUp(): void {
		$this->orders  = new In_Memory_Order_Repository();
		$this->ledger  = new In_Memory_Payment_Ledger( $this->orders );
		$this->matcher = new Payment_Matcher( $this->ledger, $this->orders, new Fixed_Clock( new DateTimeImmutable( '2026-12-16 10:00 UTC' ) ) );

		foreach ( array(
			1 => Order_Status::Pending_Payment,
			2 => Order_Status::Overdue,
			3 => Order_Status::Cancelled,
			4 => Order_Status::Paid,
			5 => Order_Status::Pending_Payment,
		) as $id => $status ) {
			$this->orders->add( $id, $status, '2026-12-19 10:00 UTC' );
			$this->ledger->order_data[ $id ] = array(
				'symbol' => (string) ( 100 + $id ),
				'total'  => 35000,
			);
		}
	}

	/**
	 * Tests every automatic rule; a re-run changes nothing.
	 */
	public function test_rules(): void {
		$this->ledger->add( 1, 35000, '101' );
		$this->ledger->add( 2, 35000, '102' );
		$this->ledger->add( 3, 35000, '103' );
		$this->ledger->add( 4, 35000, '104' );
		$this->ledger->add( 5, 40000, '105' );
		$this->ledger->add( 6, 35000, '999' );
		$this->ledger->add( 7, 35000, '' );

		$this->assertSame( 2, $this->matcher->match_pending() );
		$expected = array(
			1 => 'matched',
			2 => 'matched',
			3 => 'needs_review:late',
			4 => 'needs_review:duplicate',
			5 => 'needs_review:overpaid',
			6 => 'needs_review:unknown_symbol',
			7 => 'needs_review:unknown_symbol',
		);
		$this->assertSame( $expected, $this->ledger->states() );
		$this->assertSame( array( Order_Status::Paid, Order_Status::Paid, Order_Status::Cancelled, Order_Status::Paid, Order_Status::Pending_Payment ), array_map( fn ( int $id ): Order_Status => $this->status( $id ), array( 1, 2, 3, 4, 5 ) ) );
		$this->assertNull( $this->orders->history[1][0]->actor, 'Automatic.' );
		$this->assertSame( Order_Change::PAID, $this->orders->history[1][0]->reason );

		$this->assertSame( 0, $this->matcher->match_pending() );
		$this->assertSame( $expected, $this->ledger->states() );
	}

	/**
	 * Tests partial payments adding up, and an unknown symbol matched later.
	 */
	public function test_partial_and_later_order(): void {
		$this->ledger->add( 1, 15000, '101' );
		$this->matcher->match_pending();
		$this->assertSame( array( 1 => 'needs_review:partial' ), $this->ledger->states() );

		$this->ledger->add( 2, 20000, '101' );
		$this->ledger->add( 3, 35000, '106' );
		$this->assertSame( 1, $this->matcher->match_pending() );
		$this->assertSame( array( 'matched', 'matched', 'needs_review:unknown_symbol' ), array_values( $this->ledger->states() ) );
		$this->assertSame( Order_Status::Paid, $this->status( 1 ) );

		$this->orders->add( 6, Order_Status::Pending_Payment, '2026-12-19 10:00 UTC' );
		$this->ledger->order_data[6] = array(
			'symbol' => '106',
			'total'  => 35000,
		);
		$this->assertSame( 1, $this->matcher->match_pending(), 'The order was placed after the payment came.' );
	}

	/**
	 * Tests the manual actions.
	 */
	public function test_manual_actions(): void {
		$this->ledger->add( 1, 40000, '105' );
		$this->ledger->add( 2, 35000, '' );
		$this->ledger->add( 3, 35000, '103' );
		$this->matcher->match_pending();

		$this->assertSame( 'note', $this->error( fn () => $this->matcher->pay( 1, '105', 7, '' ) ), 'Overpaid needs a note.' );
		$this->assertSame( 'symbol', $this->error( fn () => $this->matcher->pay( 2, '999', 7, '' ) ) );
		$this->assertSame( 'order_state', $this->error( fn () => $this->matcher->pay( 3, '103', 7, 'x' ) ), 'A cancelled order is not paid.' );
		$this->assertSame( 'note', $this->error( fn () => $this->matcher->resolve( 3, 7, '' ) ) );

		$this->matcher->pay( 1, '0105', 7, 'Overpaid 50 CZK, returned.' );
		$this->assertSame( Order_Status::Paid, $this->status( 5 ) );
		$this->assertSame( 7, $this->orders->history[5][0]->actor );
		$this->assertSame( 'Overpaid 50 CZK, returned.', $this->orders->history[5][0]->note );

		$this->matcher->link( 2, '101', 7, '' );
		$this->assertSame( Order_Status::Pending_Payment, $this->status( 1 ), 'Linking does not change the order.' );
		$this->assertSame( 1, $this->ledger->payments[2]->order_id );

		$this->matcher->resolve( 3, 7, 'Returned.' );
		$this->assertSame(
			array(
				1 => 'matched',
				2 => 'resolved:unknown_symbol',
				3 => 'resolved:late',
			),
			$this->ledger->states()
		);
		$this->assertSame( 'closed', $this->error( fn () => $this->matcher->resolve( 3, 7, 'Again.' ) ) );

		$this->assertSame( 'not_resolved', $this->error( fn () => $this->matcher->reopen( 1, 7, 'x' ) ), 'A matched payment stays matched.' );
		$this->assertSame( 'note', $this->error( fn () => $this->matcher->reopen( 3, 7, '' ) ) );
		$this->matcher->reopen( 3, 7, 'Not returned after all.' );
		$this->assertSame( 'needs_review:late', $this->ledger->states()[3] );
		$this->assertSame( Order_Status::Cancelled, $this->status( 3 ), 'The order is not touched.' );
	}

	/**
	 * The error code of an action.
	 *
	 * @param callable(): void $action The action.
	 */
	private function error( callable $action ): string {
		try {
			$action();
		} catch ( Invalid_Payment_Action $exception ) {
			return $exception->error_code;
		}

		return '';
	}

	/**
	 * An order's status.
	 *
	 * @param int $id The order.
	 */
	private function status( int $id ): Order_Status {
		$order = $this->orders->find( $id );
		$this->assertNotNull( $order );

		return $order->status;
	}
}

<?php
/**
 * Contains the Order_Service_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Order;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Order\Order_Change;
use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Domain\Order\Customer;
use SkautDance\Events\Domain\Order\Invalid_Order;
use SkautDance\Events\Domain\Order\Invalid_Order_Transition;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;

/**
 * Tests the order lifecycle.
 *
 * @covers \SkautDance\Events\Application\Order\Order_Service
 * @covers \SkautDance\Events\Application\Order\Order
 * @covers \SkautDance\Events\Application\Order\Order_Change
 */
final class Order_Service_Test extends TestCase {

	/**
	 * The orders.
	 *
	 * @var In_Memory_Order_Repository
	 */
	private In_Memory_Order_Repository $orders;

	/**
	 * The clock.
	 *
	 * @var Fixed_Clock
	 */
	private Fixed_Clock $clock;

	/**
	 * The service.
	 *
	 * @var Order_Service
	 */
	private Order_Service $service;

	/**
	 * Sets up the service at 2026-12-20 12:00 UTC.
	 */
	protected function setUp(): void {
		$this->orders  = new In_Memory_Order_Repository();
		$this->clock   = new Fixed_Clock( new DateTimeImmutable( '2026-12-20 12:00:00 UTC' ) );
		$this->service = new Order_Service( $this->orders, $this->clock );
	}

	/**
	 * Tests the expiry job: overdue after the deadline, cancelled after the grace period unless the event
	 * keeps unpaid orders; paid and future orders are untouched.
	 */
	public function test_expire(): void {
		$this->orders->add( 1, Order_Status::Pending_Payment, '2026-12-20 12:00:00 UTC' );
		$this->orders->add( 2, Order_Status::Pending_Payment, '2026-12-20 12:00:01 UTC' );
		$this->orders->add( 3, Order_Status::Overdue, '2026-12-19 12:00:00 UTC' );
		$this->orders->add( 4, Order_Status::Overdue, '2026-12-19 12:00:01 UTC' );
		$this->orders->add( 5, Order_Status::Overdue, '2026-12-01 00:00:00 UTC', 2 );
		$this->orders->add( 6, Order_Status::Paid, '2026-12-01 00:00:00 UTC' );
		$this->orders->keep_unpaid = array( 2 );

		$this->assertSame( 2, $this->service->expire() );
		$this->assertSame(
			array( Order_Status::Overdue, Order_Status::Pending_Payment, Order_Status::Cancelled, Order_Status::Overdue, Order_Status::Overdue, Order_Status::Paid ),
			array_map( static fn( $order ) => $order->status, array_values( $this->orders->orders ) )
		);
		$this->assertSame( array( null, Order_Change::DEADLINE_PASSED ), array( $this->orders->history[1][0]->actor, $this->orders->history[1][0]->reason ) );
		$this->assertSame( Order_Change::GRACE_EXPIRED, $this->orders->history[3][0]->reason );
		$this->assertSame( 0, $this->service->expire(), 'Nothing left to do.' );
	}

	/**
	 * Tests the admin transitions and their checks.
	 */
	public function test_admin_transitions(): void {
		$this->orders->add( 1, Order_Status::Overdue, '2026-12-19 12:00:00 UTC' );
		$this->orders->add( 2, Order_Status::Pending_Payment, '2026-12-22 12:00:00 UTC' );

		$this->expect( Invalid_Order::class, fn() => $this->service->extend( 1, 1, 7, new DateTimeImmutable( '2026-12-20 12:00:00 UTC' ) ) );
		$this->expect( Concurrent_Modification::class, fn() => $this->service->extend( 1, 2, 7, new DateTimeImmutable( '2026-12-25 12:00:00 UTC' ) ) );
		$this->expect( Not_Found::class, fn() => $this->service->cancel( 9, 1, 7 ) );

		$this->service->extend( 1, 1, 7, new DateTimeImmutable( '2026-12-25 12:00:00 UTC' ) );
		$order = $this->orders->find( 1 );
		$this->assertSame( array( Order_Status::Pending_Payment, '2026-12-25 12:00', 2 ), array( $order?->status, $order?->due_at->format( 'Y-m-d H:i' ), $order?->version ) );
		$this->assertSame( array( 7, Order_Change::DEADLINE_EXTENDED ), array( $this->orders->history[1][0]->actor, $this->orders->history[1][0]->reason ) );

		$this->service->mark_paid( 1, 2, 7, 'Cash' );
		$this->expect( Invalid_Order_Transition::class, fn() => $this->service->extend( 1, 3, 7, new DateTimeImmutable( '2026-12-26 12:00:00 UTC' ) ) );
		$this->expect( Invalid_Order_Transition::class, fn() => $this->service->mark_paid( 1, 3, 7 ) );
		$this->service->cancel( 1, 3, 7, 'Refunded' );
		$this->assertSame( Order_Status::Cancelled, $this->orders->find( 1 )?->status );
		$this->expect( Invalid_Order_Transition::class, fn() => $this->service->cancel( 1, 4, 7 ) );

		$this->service->extend( 2, 1, 7, new DateTimeImmutable( '2026-12-30 12:00:00 UTC' ) );
		$this->assertSame( Order_Status::Pending_Payment, $this->orders->find( 2 )?->status, 'A pending order stays pending.' );
	}

	/**
	 * Tests editing contact and attendee names: same status, new version, history without old values.
	 */
	public function test_update_details(): void {
		$this->orders->add( 1, Order_Status::Overdue, '2026-12-10 10:00 UTC' );
		$customer = new Customer( 'Petr', 'Novák', 'petr@example.org', '+420 777 000 111' );

		$this->service->update_details(
			1,
			1,
			7,
			$customer,
			array(
				5 => ' Eva ',
				6 => '',
			)
		);

		$this->assertSame( array( Order_Status::Overdue, 2 ), array( $this->orders->find( 1 )?->status, $this->orders->find( 1 )?->version ) );
		$this->assertSame( Order_Change::DETAILS_CHANGED, $this->orders->history[1][0]->reason );
		$this->assertSame(
			array(
				'customer'  => $customer,
				'attendees' => array(
					5 => 'Eva',
					6 => null,
				),
			),
			$this->orders->details[1]
		);
		$this->expect( Invalid_Order::class, fn () => $this->service->update_details( 1, 2, 7, null, array( 5 => str_repeat( 'x', 101 ) ) ) );
		$this->expect( Concurrent_Modification::class, fn () => $this->service->update_details( 1, 1, 7, null, array() ) );
	}

	/**
	 * Asserts that a call throws.
	 *
	 * @param class-string<\Throwable> $class The exception.
	 * @param callable                 $call  The call.
	 */
	private function expect( string $class, callable $call ): void {
		try {
			$call();
		} catch ( \Throwable $exception ) {
			$this->assertInstanceOf( $class, $exception );

			return;
		}

		$this->fail( $class . ' not thrown.' );
	}
}

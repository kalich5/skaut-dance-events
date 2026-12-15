<?php
/**
 * Contains the Email_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Email;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Application\Email\Queued_Email;
use SkautDance\Events\Application\Order\Placed_Order;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Payment\Variable_Symbol;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;

/**
 * Tests which emails status changes send, retries and placeholders.
 *
 * @covers \SkautDance\Events\Application\Email\Email_Type
 * @covers \SkautDance\Events\Application\Email\Queued_Email
 * @covers \SkautDance\Events\Infrastructure\WordPress\Email_Templates::fill
 * @covers \SkautDance\Events\Infrastructure\WordPress\Email_Templates::option
 */
final class Email_Test extends TestCase {

	/**
	 * Tests the email of each status change.
	 */
	public function test_types(): void {
		$this->assertSame(
			array( null, Email_Type::Overdue, Email_Type::Paid, Email_Type::Cancelled ),
			array_map( Email_Type::for_status( ... ), array( Order_Status::Pending_Payment, Order_Status::Overdue, Order_Status::Paid, Order_Status::Cancelled ) )
		);
		$this->assertSame( array( true, true, true, false, false ), array_map( static fn( Email_Type $type ): bool => $type->has_payment(), Email_Type::cases() ) );
		$this->assertSame( 'skaut_dance_events_email_paid_body', Email_Templates::option( Email_Type::Paid, 'body' ) );
	}

	/**
	 * Tests the back-off and whether a reminder is still needed.
	 */
	public function test_retry_and_current(): void {
		$now = new DateTimeImmutable( '2026-12-16 10:00:00 UTC' );

		$this->assertSame( '10:05', self::email( Email_Type::Order_Created, 0 )->retry_at( $now )?->format( 'H:i' ) );
		$this->assertSame( '10:30', self::email( Email_Type::Order_Created, 1 )->retry_at( $now )?->format( 'H:i' ) );
		$this->assertNull( self::email( Email_Type::Order_Created, 2 )->retry_at( $now ), 'The third attempt is the last.' );

		$this->assertTrue( self::email( Email_Type::Payment_Reminder, 0 )->is_current() );
		$this->assertFalse( self::email( Email_Type::Payment_Reminder, 0, Order_Status::Paid )->is_current() );
		$this->assertTrue( self::email( Email_Type::Paid, 0, Order_Status::Paid )->is_current() );
	}

	/**
	 * Tests placeholder replacement; unknown placeholders stay.
	 */
	public function test_fill(): void {
		$this->assertSame(
			'Ahoj Jana, VS 2026000001 {unknown}',
			Email_Templates::fill(
				'Ahoj {first_name}, VS {variable_symbol} {unknown}',
				array(
					'{first_name}'      => 'Jana',
					'{variable_symbol}' => '2026000001',
				)
			)
		);
	}

	/**
	 * A queued email.
	 *
	 * @param Email_Type   $type     The email.
	 * @param int          $attempts Attempts so far.
	 * @param Order_Status $status   The order status.
	 */
	private static function email( Email_Type $type, int $attempts, Order_Status $status = Order_Status::Pending_Payment ): Queued_Email {
		$order = new Placed_Order( 1, Variable_Symbol::from_parts( 2026, 1 ), $status, new Money( 35000, Currency::czk() ), new DateTimeImmutable( '2026-12-19 10:00:00 UTC' ) );

		return new Queued_Email( 1, $type, $attempts, $order, 'Jana', 'Nováková', 'jana@example.org', 'Ples' );
	}
}

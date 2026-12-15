<?php
/**
 * Contains the Order_Status_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Order\Invalid_Order_Transition;
use SkautDance\Events\Domain\Order\Order_Status;
use SkautDance\Events\Domain\Shared\Domain_Exception;

/**
 * Tests the order status transitions against requirement 06.
 *
 * @covers \SkautDance\Events\Domain\Order\Order_Status
 * @covers \SkautDance\Events\Domain\Order\Invalid_Order_Transition
 */
final class Order_Status_Test extends TestCase {

	/**
	 * The allowed transitions, copied from requirement 06.
	 */
	private const ALLOWED = array(
		'pending_payment' => array( 'paid', 'overdue', 'cancelled' ),
		'overdue'         => array( 'paid', 'pending_payment', 'cancelled' ),
		'paid'            => array( 'cancelled' ),
		'cancelled'       => array(),
	);

	/**
	 * Tests every pair of statuses.
	 */
	public function test_transition_matrix(): void {
		$this->assertCount( 4, Order_Status::cases() );

		foreach ( Order_Status::cases() as $from ) {
			foreach ( Order_Status::cases() as $to ) {
				$allowed = in_array( $to->value, self::ALLOWED[ $from->value ], true );

				$this->assertSame( $allowed, $from->can_transition_to( $to ), "{$from->value} -> {$to->value}" );

				if ( $allowed ) {
					$this->assertSame( $to, $from->transition_to( $to ) );
				}
			}
		}
	}

	/**
	 * Tests that a forbidden transition throws a domain exception naming both statuses.
	 */
	public function test_forbidden_transition_throws(): void {
		try {
			Order_Status::Cancelled->transition_to( Order_Status::Paid );
			$this->fail( 'Expected an exception.' );
		} catch ( Invalid_Order_Transition $exception ) {
			$this->assertInstanceOf( Domain_Exception::class, $exception );
			$this->assertSame( Order_Status::Cancelled, $exception->from );
			$this->assertSame( Order_Status::Paid, $exception->to );
		}
	}

	/**
	 * Tests the stored values, which must never change once orders exist.
	 */
	public function test_stored_values(): void {
		$this->assertSame(
			array_keys( self::ALLOWED ),
			array_map( static fn ( Order_Status $status ): string => $status->value, Order_Status::cases() )
		);
	}
}

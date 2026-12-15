<?php
/**
 * Contains the Ticket_Type_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Ticket;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Money\Currency;
use SkautDance\Events\Domain\Money\Money;
use SkautDance\Events\Domain\Shared\Domain_Exception;
use SkautDance\Events\Domain\Ticket\Invalid_Ticket_Type;
use SkautDance\Events\Domain\Ticket\Price_Calculator;
use SkautDance\Events\Domain\Ticket\Priced_Line;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Selection;
use SkautDance\Events\Domain\Ticket\Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Data;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Locked;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;
use SkautDance\Events\Tests\Unit\Event\Event_Test;

/**
 * Tests ticket type validation, the lock rules, the sales window and prices.
 *
 * @covers \SkautDance\Events\Domain\Ticket\Ticket_Type
 * @covers \SkautDance\Events\Domain\Ticket\Ticket_Type_Data
 * @covers \SkautDance\Events\Domain\Ticket\Ticket_Selection
 * @covers \SkautDance\Events\Domain\Ticket\Price_Calculator
 * @covers \SkautDance\Events\Domain\Ticket\Priced_Line
 * @covers \SkautDance\Events\Domain\Ticket\Invalid_Ticket_Type
 */
final class Ticket_Type_Test extends TestCase {

	/**
	 * Valid ticket type fields with overrides; prices in whole CZK.
	 *
	 * @param array<string, mixed> $overrides Constructor arguments to replace.
	 */
	public static function data( array $overrides = array() ): Ticket_Type_Data {
		$args = array_merge(
			array(
				'name'        => 'Standard',
				'description' => '',
				'kind'        => Ticket_Kind::Seated,
				'price'       => self::czk( 350 ),
				'table_price' => null,
				'capacity'    => null,
				'sales_start' => null,
				'sales_end'   => null,
				'visibility'  => Ticket_Visibility::Public,
				'active'      => true,
			),
			$overrides
		);

		return new Ticket_Type_Data( ...$args );
	}

	/**
	 * An amount in whole CZK.
	 *
	 * @param int $crowns The amount.
	 */
	public static function czk( int $crowns ): Money {
		return new Money( $crowns * 100, Currency::czk() );
	}

	/**
	 * Tests the field rules.
	 *
	 * @dataProvider provide_invalid_data
	 *
	 * @param array<string, mixed> $overrides The invalid fields.
	 * @param string               $field     The expected field.
	 * @param string               $code      The expected error.
	 */
	public function test_invalid_data( array $overrides, string $field, string $code ): void {
		try {
			self::data( $overrides );
			$this->fail( 'Expected a validation error.' );
		} catch ( Invalid_Ticket_Type $exception ) {
			$this->assertSame( array( $field, $code ), array( $exception->field, $exception->error_code ) );
		}
	}

	/**
	 * Invalid fields.
	 *
	 * @return array<string, array{array<string, mixed>, string, string}>
	 */
	public static function provide_invalid_data(): array {
		return array(
			'empty name'                => array( array( 'name' => '  ' ), 'name', 'required' ),
			'long name'                 => array( array( 'name' => str_repeat( 'á', 101 ) ), 'name', 'too_long' ),
			'long description'          => array( array( 'description' => str_repeat( 'x', 2001 ) ), 'description', 'too_long' ),
			'table price when standing' => array(
				array(
					'kind'        => Ticket_Kind::Standing,
					'capacity'    => 50,
					'table_price' => self::czk( 1 ),
				),
				'table_price',
				'not_allowed',
			),
			'standing without capacity' => array( array( 'kind' => Ticket_Kind::Standing ), 'capacity', 'required' ),
			'standing zero capacity'    => array(
				array(
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 0,
				),
				'capacity',
				'required',
			),
			'seated with capacity'      => array( array( 'capacity' => 10 ), 'capacity', 'not_allowed' ),
			'sales end before start'    => array(
				array(
					'sales_start' => new DateTimeImmutable( '2027-02-01 10:00 UTC' ),
					'sales_end'   => new DateTimeImmutable( '2027-02-01 10:00 UTC' ),
				),
				'sales_end',
				'before_start',
			),
		);
	}

	/**
	 * Tests that the name is trimmed and a zero price is allowed.
	 */
	public function test_valid_data(): void {
		$data = self::data(
			array(
				'name'  => '  VIP ',
				'price' => Money::zero( Currency::czk() ),
			)
		);

		$this->assertSame( 'VIP', $data->name );
		$this->assertTrue( $data->price->is_zero() );
	}

	/**
	 * Tests what may change after sales opened: prices and dates yes; kind, deletion and lower capacity no.
	 */
	public function test_lock_rules(): void {
		$now      = new DateTimeImmutable( '2027-01-01 10:00 UTC' );
		$standing = array(
			'kind'     => Ticket_Kind::Standing,
			'capacity' => 100,
		);
		$type     = Ticket_Type::create( new Event_Id( 1 ), self::data( $standing ), $now );

		$changed = $type->with_data(
			self::data(
				array_merge(
					$standing,
					array(
						'price'    => self::czk( 400 ),
						'capacity' => 150,
					)
				)
			),
			Event_Status::Sales_Open,
			$now
		);
		$this->assertSame( 150, $changed->data->capacity, 'Raising capacity and price is allowed after sales opened.' );

		$type->with_data( self::data(), Event_Status::Preparing, $now );
		$type->assert_deletable( Event_Status::Draft );

		foreach ( array( self::data(), self::data( array_merge( $standing, array( 'capacity' => 99 ) ) ) ) as $data ) {
			try {
				$type->with_data( $data, Event_Status::Sales_Paused, $now );
				$this->fail( 'Expected a lock.' );
			} catch ( Ticket_Type_Locked ) {
				$this->addToAssertionCount( 1 );
			}
		}

		$this->expectException( Ticket_Type_Locked::class );
		$type->assert_deletable( Event_Status::Sales_Open );
	}

	/**
	 * Tests the sales window: active, the event on sale, and the type's own dates.
	 */
	public function test_is_on_sale(): void {
		$now   = new DateTimeImmutable( '2027-02-01 12:00 UTC' );
		$event = Event::create( Event_Test::data(), $now )->with_status( Event_Status::Preparing, $now )->with_status( Event_Status::Sales_Open, $now );
		$type  = static fn( array $overrides ): Ticket_Type => Ticket_Type::create( new Event_Id( 1 ), self::data( $overrides ), $now );

		$this->assertTrue( $type( array() )->is_on_sale( $event, $now ) );
		$this->assertTrue( $type( array( 'visibility' => Ticket_Visibility::Hidden ) )->is_on_sale( $event, $now ), 'Hidden types can be sold by admins.' );
		$this->assertFalse( $type( array( 'active' => false ) )->is_on_sale( $event, $now ) );
		$this->assertFalse( $type( array( 'sales_start' => $now->modify( '+1 second' ) ) )->is_on_sale( $event, $now ) );
		$this->assertFalse( $type( array( 'sales_end' => $now ) )->is_on_sale( $event, $now ), 'The end is exclusive.' );
		$this->assertFalse( $type( array() )->is_on_sale( $event->with_status( Event_Status::Sales_Paused, $now ), $now ) );
	}

	/**
	 * Tests single seats, whole tables with and without a table price, and standing tickets.
	 */
	public function test_prices(): void {
		$now      = new DateTimeImmutable();
		$standard = Ticket_Type::create( new Event_Id( 1 ), self::data( array( 'table_price' => self::czk( 2500 ) ) ), $now );
		$plain    = Ticket_Type::create( new Event_Id( 1 ), self::data(), $now );
		$standing = Ticket_Type::create(
			new Event_Id( 1 ),
			self::data(
				array(
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 100,
					'price'    => new Money( 19950, Currency::czk() ),
				)
			),
			$now
		);

		$this->assertTrue( Price_Calculator::line( new Ticket_Selection( $standard, 8, false ) )->total->equals( self::czk( 2800 ) ), '8 × 350 = 2800.' );
		$table = Price_Calculator::line( new Ticket_Selection( $standard, 8, true ) );
		$this->assertTrue( $table->total->equals( self::czk( 2500 ) ), 'The whole-table price.' );
		$this->assertTrue( $table->table_price_used );
		$this->assertTrue( $table->unit_price->equals( self::czk( 350 ) ) );
		$this->assertTrue( Price_Calculator::line( new Ticket_Selection( $plain, 6, true ) )->total->equals( self::czk( 2100 ) ), 'Without a table price, a table costs seats × price.' );

		$quote = Price_Calculator::quote( array( new Ticket_Selection( $standard, 8, true ), new Ticket_Selection( $standing, 3, false ), new Ticket_Selection( $plain, 1, false ) ) );
		$this->assertCount( 3, $quote['lines'] );
		$this->assertSame( 250000 + 59850 + 35000, $quote['total']->minor_amount() );

		// 2500 over 8 seats: 312.50 each, exact; 1000.00 + 0.01 over 3 seats spreads the remainder.
		$this->assertSame( array_fill( 0, 8, 31250 ), array_map( static fn( Money $m ): int => $m->minor_amount(), Price_Calculator::per_ticket( $table ) ) );
		$odd = Price_Calculator::per_ticket( new Priced_Line( new Ticket_Selection( $standard, 3, true ), self::czk( 350 ), new Money( 100001, Currency::czk() ), true ) );
		$this->assertSame( array( 33334, 33334, 33333 ), array_map( static fn( Money $m ): int => $m->minor_amount(), $odd ) );
		$this->assertSame( array( 35000, 35000 ), array_map( static fn( Money $m ): int => $m->minor_amount(), Price_Calculator::per_ticket( Price_Calculator::line( new Ticket_Selection( $standard, 2, false ) ) ) ) );
	}

	/**
	 * Tests invalid selections and overflow.
	 */
	public function test_invalid_selections(): void {
		$now      = new DateTimeImmutable();
		$standing = Ticket_Type::create(
			new Event_Id( 1 ),
			self::data(
				array(
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 1,
				)
			),
			$now
		);

		foreach ( array( array( $standing, 1, true ), array( $standing, 0, false ) ) as $args ) {
			try {
				new Ticket_Selection( ...$args );
				$this->fail( 'Expected an invalid selection.' );
			} catch ( Invalid_Ticket_Type ) {
				$this->addToAssertionCount( 1 );
			}
		}

		$expensive = Ticket_Type::create( new Event_Id( 1 ), self::data( array( 'price' => new Money( PHP_INT_MAX, Currency::czk() ) ) ), $now );
		$this->expectException( Domain_Exception::class );
		Price_Calculator::line( new Ticket_Selection( $expensive, 2, false ) );
	}
}

<?php
/**
 * Contains the Event_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Event;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Data;
use SkautDance\Events\Domain\Event\Event_Not_Deletable;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Event\Invalid_Event;
use SkautDance\Events\Domain\Event\Invalid_Event_Transition;

/**
 * Tests the event entity and its data validation.
 *
 * @covers \SkautDance\Events\Domain\Event\Event
 * @covers \SkautDance\Events\Domain\Event\Event_Data
 * @covers \SkautDance\Events\Domain\Event\Invalid_Event
 */
final class Event_Test extends TestCase {

	/**
	 * Valid event data with overrides.
	 *
	 * @param array<string, mixed> $overrides Constructor arguments to replace.
	 */
	public static function data( array $overrides = array() ): Event_Data {
		$args = array_merge(
			array(
				'name'               => 'Spring Ball',
				'venue'              => 'Hall',
				'notes'              => '',
				'starts_at'          => new DateTimeImmutable( '2027-03-01 19:00:00 UTC' ),
				'ends_at'            => new DateTimeImmutable( '2027-03-02 02:00:00 UTC' ),
				'sales_start'        => null,
				'sales_end'          => null,
				'auto_cancel_unpaid' => true,
			),
			$overrides
		);

		return new Event_Data( ...$args );
	}

	/**
	 * Tests trimming and defaults of a new event.
	 */
	public function test_create(): void {
		$now   = new DateTimeImmutable( '2027-01-01 10:00:00 UTC' );
		$event = Event::create( self::data( array( 'name' => '  Spring Ball  ' ) ), $now );

		$this->assertNull( $event->id );
		$this->assertSame( 'Spring Ball', $event->data->name );
		$this->assertSame( Event_Status::Draft, $event->status );
		$this->assertSame( 1, $event->version );
		$this->assertSame( $now, $event->created_at );
		$this->assertSame( $now, $event->updated_at );
		$this->assertTrue( $event->data->auto_cancel_unpaid );
	}

	/**
	 * Tests the field validation with stable error codes.
	 *
	 * @dataProvider invalid_data
	 *
	 * @param array<string, mixed> $overrides The invalid arguments.
	 * @param string               $field     The expected field.
	 * @param string               $code      The expected error code.
	 */
	public function test_invalid_data( array $overrides, string $field, string $code ): void {
		try {
			self::data( $overrides );
			$this->fail( 'Expected an exception.' );
		} catch ( Invalid_Event $exception ) {
			$this->assertSame( $field, $exception->field );
			$this->assertSame( $code, $exception->error_code );
		}
	}

	/**
	 * Invalid event data.
	 *
	 * @return array<string, array{array<string, mixed>, string, string}>
	 */
	public static function invalid_data(): array {
		$start = new DateTimeImmutable( '2027-03-01 19:00:00 UTC' );

		return array(
			'empty name'             => array( array( 'name' => '   ' ), 'name', 'required' ),
			'long name'              => array( array( 'name' => str_repeat( 'á', 201 ) ), 'name', 'too_long' ),
			'long venue'             => array( array( 'venue' => str_repeat( 'x', 201 ) ), 'venue', 'too_long' ),
			'long notes'             => array( array( 'notes' => str_repeat( 'x', 5001 ) ), 'notes', 'too_long' ),
			'no tickets'             => array( array( 'max_tickets' => 0 ), 'max_tickets', 'out_of_range' ),
			'too many tickets'       => array( array( 'max_tickets' => 101 ), 'max_tickets', 'out_of_range' ),
			'end equals start'       => array( array( 'ends_at' => $start ), 'ends_at', 'before_start' ),
			'end before start'       => array( array( 'ends_at' => $start->modify( '-1 minute' ) ), 'ends_at', 'before_start' ),
			'sales end before start' => array(
				array(
					'sales_start' => $start,
					'sales_end'   => $start->modify( '-1 day' ),
				),
				'sales_end',
				'before_start',
			),
		);
	}

	/**
	 * Tests that limits count characters, not bytes.
	 */
	public function test_length_limits_count_characters(): void {
		$this->assertSame( 200, mb_strlen( self::data( array( 'name' => str_repeat( 'ř', 200 ) ) )->name ) );
	}

	/**
	 * Tests status changes keep the identity and reject forbidden transitions.
	 */
	public function test_with_status(): void {
		$created = new DateTimeImmutable( '2027-01-01 10:00:00 UTC' );
		$later   = $created->modify( '+1 hour' );
		$event   = Event::create( self::data(), $created )->with_status( Event_Status::Preparing, $later );

		$this->assertSame( Event_Status::Preparing, $event->status );
		$this->assertSame( $created, $event->created_at );
		$this->assertSame( $later, $event->updated_at );

		$this->expectException( Invalid_Event_Transition::class );
		$event->with_status( Event_Status::Closed, $later );
	}

	/**
	 * Tests that deletion is refused after Preparing.
	 */
	public function test_assert_deletable(): void {
		$now   = new DateTimeImmutable( '2027-01-01 10:00:00 UTC' );
		$event = Event::create( self::data(), $now );
		$event->assert_deletable();

		$this->expectException( Event_Not_Deletable::class );
		$event->with_status( Event_Status::Preparing, $now )->with_status( Event_Status::Sales_Open, $now )->assert_deletable();
	}

	/**
	 * Tests the sales window as a condition of selling.
	 */
	public function test_is_on_sale(): void {
		$start = new DateTimeImmutable( '2027-02-01 00:00:00 UTC' );
		$end   = new DateTimeImmutable( '2027-02-10 00:00:00 UTC' );
		$data  = self::data(
			array(
				'sales_start' => $start,
				'sales_end'   => $end,
			)
		);
		$draft = Event::create( $data, $start );
		$open  = $draft->with_status( Event_Status::Preparing, $start )->with_status( Event_Status::Sales_Open, $start );

		$this->assertFalse( $draft->is_on_sale( $start ), 'Draft is never on sale.' );
		$this->assertFalse( $open->is_on_sale( $start->modify( '-1 second' ) ) );
		$this->assertTrue( $open->is_on_sale( $start ) );
		$this->assertTrue( $open->is_on_sale( $end->modify( '-1 second' ) ) );
		$this->assertFalse( $open->is_on_sale( $end ) );
		$this->assertTrue( Event::create( self::data(), $start )->with_status( Event_Status::Preparing, $start )->with_status( Event_Status::Sales_Open, $start )->is_on_sale( $end ), 'No window means no limit.' );
		$this->assertFalse( $open->with_status( Event_Status::Sales_Paused, $start )->is_on_sale( $start ) );
	}
}

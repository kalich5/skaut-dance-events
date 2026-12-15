<?php
/**
 * Contains the Public_Hall_Map_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Frontend;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Frontend\Sales_State;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;
use SkautDance\Events\Infrastructure\Rest\Hall_Map_Json;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Hall\In_Memory_Event_Hall_Repository;
use SkautDance\Events\Tests\Unit\Hall\In_Memory_Hall_Template_Repository;
use SkautDance\Events\Tests\Unit\Reservation\Fake_Reservation_Repository;
use SkautDance\Events\Tests\Unit\Ticket\In_Memory_Ticket_Type_Repository;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;

/**
 * Tests what the public hall map shows: visibility, seat states and counts.
 *
 * @covers \SkautDance\Events\Application\Frontend\Public_Hall_Map
 * @covers \SkautDance\Events\Application\Frontend\Hall_Map
 * @covers \SkautDance\Events\Application\Frontend\Sales_State
 * @covers \SkautDance\Events\Infrastructure\Rest\Hall_Map_Json
 */
final class Public_Hall_Map_Test extends TestCase {

	private const NOW = '2027-01-01 10:00:00 UTC';

	/**
	 * The events.
	 *
	 * @var In_Memory_Event_Repository
	 */
	private In_Memory_Event_Repository $events;

	/**
	 * The event use cases.
	 *
	 * @var Event_Service
	 */
	private Event_Service $event_service;

	/**
	 * The hall use cases.
	 *
	 * @var Event_Hall_Service
	 */
	private Event_Hall_Service $hall_service;

	/**
	 * The template use cases.
	 *
	 * @var Hall_Template_Service
	 */
	private Hall_Template_Service $template_service;

	/**
	 * The ticket type use cases.
	 *
	 * @var Ticket_Type_Service
	 */
	private Ticket_Type_Service $type_service;

	/**
	 * The query under test.
	 *
	 * @var Public_Hall_Map
	 */
	private Public_Hall_Map $maps;

	/**
	 * The held seats and tickets.
	 *
	 * @var Fake_Reservation_Repository
	 */
	private Fake_Reservation_Repository $holds;

	/**
	 * Sets up the services.
	 */
	protected function setUp(): void {
		$clock                  = new Fixed_Clock( new DateTimeImmutable( self::NOW ) );
		$templates              = new In_Memory_Hall_Template_Repository();
		$this->events           = new In_Memory_Event_Repository();
		$types                  = new In_Memory_Ticket_Type_Repository( $this->events );
		$halls                  = new In_Memory_Event_Hall_Repository( $this->events );
		$this->event_service    = new Event_Service( $this->events, $clock );
		$this->template_service = new Hall_Template_Service( $templates, $clock );
		$this->hall_service     = new Event_Hall_Service( $this->events, $templates, $halls, $clock );
		$this->type_service     = new Ticket_Type_Service( $this->events, $types, $halls, $clock );
		$this->holds            = new Fake_Reservation_Repository();
		$this->maps             = new Public_Hall_Map( $this->events, $halls, $types, $clock, $this->holds );
	}

	/**
	 * Tests that only Sales Open, Sales Paused and Closed events are public.
	 */
	public function test_visibility(): void {
		$event = $this->event_service->create( Event_Test::data() );

		$this->assertNull( $this->maps->for_event( 0 ) );
		$this->assertNull( $this->maps->for_event( 999 ) );
		$this->assertNull( $this->maps->for_event( $event->value() ), 'Draft' );
		$this->status( $event, Event_Status::Preparing );
		$this->assertNull( $this->maps->for_event( $event->value() ), 'Preparing' );
		$this->status( $event, Event_Status::Sales_Open );
		$this->assertSame( Sales_State::Open, $this->maps->for_event( $event->value() )?->sales );
		$this->status( $event, Event_Status::Sales_Paused );
		$this->assertSame( Sales_State::Paused, $this->maps->for_event( $event->value() )?->sales );
		$this->status( $event, Event_Status::Closed );
		$this->assertSame( Sales_State::Ended, $this->maps->for_event( $event->value() )?->sales );
		$this->status( $event, Event_Status::Archived );
		$this->assertNull( $this->maps->for_event( $event->value() ), 'Archived' );
	}

	/**
	 * Tests seat states and counts: public and on sale, outside the type window, hidden, inactive, standing.
	 */
	public function test_seat_states(): void {
		$event    = $this->event_service->create( Event_Test::data() );
		$template = $this->template_service->create( 'Sokolovna', '', 2000, 1500 );
		$this->template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		$this->hall_service->assign( $event, 1, $template );

		$standard = $this->type_service->create( $event, Ticket_Type_Test::data() );
		$late     = $this->type_service->create( $event, Ticket_Type_Test::data( array( 'sales_start' => new DateTimeImmutable( '2027-02-01 00:00:00 UTC' ) ) ) );
		$hidden   = $this->type_service->create( $event, Ticket_Type_Test::data( array( 'visibility' => Ticket_Visibility::Hidden ) ) );
		$this->type_service->create( $event, Ticket_Type_Test::data( array( 'active' => false ) ) );
		$standing = $this->type_service->create(
			$event,
			Ticket_Type_Test::data(
				array(
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 50,
				)
			)
		);
		$this->type_service->assign(
			$event,
			2,
			array(
				't1' => $standard->value(),
				't2' => $late->value(),
				's1' => $hidden->value(),
			)
		);
		$this->status( $event, Event_Status::Preparing );
		$this->status( $event, Event_Status::Sales_Open );

		$map = $this->maps->for_event( $event->value() );
		$this->assertNotNull( $map );
		$this->assertNotNull( $map->layout );
		$this->assertSame( array( $standard->value(), $late->value(), $standing->value() ), array_map( static fn( $type ): int => (int) $type->id?->value(), $map->types ), 'Hidden and inactive types are left out.' );
		$this->assertSame(
			array(
				$standard->value() => 8,
				$late->value()     => 0,
				$standing->value() => 50,
			),
			$map->available
		);
		$this->assertTrue( $map->seats['t1:1']['available'] );
		$this->assertFalse( $map->seats['t2:1']['available'], 'Outside the type sales window.' );
		$this->assertArrayNotHasKey( 't2:6', $map->seats, 'Disabled seats are not seats.' );
		$this->assertArrayNotHasKey( 's1', $map->seats, 'A hidden type is not shown.' );

		$this->status( $event, Event_Status::Sales_Paused );
		$paused = $this->maps->for_event( $event->value() );
		$this->assertNotNull( $paused );
		$this->assertFalse( $paused->seats['t1:1']['available'] );
		$this->assertSame( 0, $paused->available[ $standing->value() ] );
	}

	/**
	 * Tests the public JSON: minor units, ISO times in UTC, only public types, no notes, all seats listed.
	 */
	public function test_json(): void {
		$event    = $this->event_service->create( Event_Test::data( array( 'notes' => 'Internal note' ) ) );
		$template = $this->template_service->create( 'Sokolovna', '', 2000, 1500 );
		$this->template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		$this->hall_service->assign( $event, 1, $template );
		$standard = $this->type_service->create( $event, Ticket_Type_Test::data( array( 'table_price' => Ticket_Type_Test::czk( 2500 ) ) ) );
		$hidden   = $this->type_service->create( $event, Ticket_Type_Test::data( array( 'visibility' => Ticket_Visibility::Hidden ) ) );
		$this->type_service->assign(
			$event,
			2,
			array(
				't1' => $standard->value(),
				's1' => $hidden->value(),
			)
		);
		$this->status( $event, Event_Status::Preparing );
		$this->status( $event, Event_Status::Sales_Open );

		$map = $this->maps->for_event( $event->value() );
		$this->assertNotNull( $map );
		$hall = Hall_Map_Json::hall( $map );
		$this->assertSame( array( 'id', 'name', 'venue', 'starts_at', 'ends_at', 'sales_start', 'sales_end', 'sales' ), array_keys( $hall['event'] ), 'Notes are never exposed.' );
		$this->assertSame( array( 'event', 'hall', 'ticket_types', 'seats' ), array_keys( $hall ) );
		$this->assertSame( '2027-03-01T19:00:00Z', $hall['event']['starts_at'] );
		$this->assertNull( $hall['event']['sales_start'] );
		$this->assertSame( 'open', $hall['event']['sales'] );
		$this->assertSame(
			array(
				array(
					'id'          => $standard->value(),
					'name'        => 'Standard',
					'description' => '',
					'kind'        => 'seated',
					'price'       => array(
						'amount'   => 35000,
						'currency' => 'CZK',
					),
					'table_price' => array(
						'amount'   => 250000,
						'currency' => 'CZK',
					),
					'capacity'    => null,
				),
			),
			$hall['ticket_types'],
			'The hidden type is left out.'
		);
		$seats = array_column( $hall['seats'], 'ticket_type', 'key' );
		$this->assertCount( 14, $seats, 'All seats, for sale or not.' );
		$this->assertSame( $standard->value(), $seats['t1:1'] );
		$this->assertNull( $seats['s1'], 'A seat of a hidden type has no public type.' );
		$this->assertNull( $seats['t2:1'] );

		$availability = Hall_Map_Json::availability( $map );
		$this->assertSame( 'available', ( (array) $availability['seats'] )['t1:1'] );
		$this->assertArrayNotHasKey( 's1', (array) $availability['seats'] );
		$this->assertSame(
			array(
				array(
					'id'        => $standard->value(),
					'available' => 8,
				),
			),
			$availability['ticket_types']
		);

		$this->holds->seats[ $event->value() ] = array( 't1:2' );
		$held                                  = $this->maps->for_event( $event->value() );
		$this->assertNotNull( $held );
		$this->assertSame( 'reserved', ( (array) Hall_Map_Json::availability( $held )['seats'] )['t1:2'], 'A held seat is reserved.' );
		$this->assertSame( 7, $held->available[ $standard->value() ] );

		$this->holds->sold[ $event->value() ] = array( 't1:3' );
		$sold                                 = $this->maps->for_event( $event->value() );
		$this->assertNotNull( $sold );
		$this->assertSame( 'unavailable', ( (array) Hall_Map_Json::availability( $sold )['seats'] )['t1:3'], 'A sold seat is unavailable.' );
		$this->assertSame( 6, $sold->available[ $standard->value() ] );
	}

	/**
	 * Tests that an event without a hall shows its types only.
	 */
	public function test_without_hall(): void {
		$event = $this->event_service->create( Event_Test::data() );
		$this->status( $event, Event_Status::Preparing );
		$this->status( $event, Event_Status::Sales_Open );

		$map = $this->maps->for_event( $event->value() );
		$this->assertNotNull( $map );
		$this->assertNull( $map->layout );
		$this->assertSame( array(), $map->seats );
	}

	/**
	 * Tests the sales message from the event sales window.
	 */
	public function test_sales_state(): void {
		$now   = new DateTimeImmutable( self::NOW );
		$event = static fn( ?string $start, ?string $end ): Event => ( new Event(
			new Event_Id( 1 ),
			Event_Test::data(
				array(
					'sales_start' => null === $start ? null : new DateTimeImmutable( $start ),
					'sales_end'   => null === $end ? null : new DateTimeImmutable( $end ),
				)
			),
			Event_Status::Sales_Open,
			1,
			$now,
			$now
		) );

		$this->assertSame( Sales_State::Open, Sales_State::of( $event( null, null ), $now ) );
		$this->assertSame( Sales_State::Not_Started, Sales_State::of( $event( '2027-01-02 00:00:00 UTC', null ), $now ) );
		$this->assertSame( Sales_State::Ended, Sales_State::of( $event( null, self::NOW ), $now ), 'The end is exclusive.' );
	}

	/**
	 * Moves an event to a status.
	 *
	 * @param Event_Id     $event  The event.
	 * @param Event_Status $status The target status.
	 */
	private function status( Event_Id $event, Event_Status $status ): void {
		$this->event_service->change_status( $event, (int) $this->events->find( $event )?->version, $status );
	}
}

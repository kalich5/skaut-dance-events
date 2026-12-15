<?php
/**
 * Contains the Event_Hall_Service_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Hall;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Event_Hall;
use SkautDance\Events\Domain\Hall\Event_Hall_Locked;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;

/**
 * Tests the event hall snapshot: seat expansion and the assignment rules.
 *
 * @covers \SkautDance\Events\Application\Hall\Event_Hall_Service
 * @covers \SkautDance\Events\Domain\Hall\Event_Hall
 * @covers \SkautDance\Events\Domain\Hall\Event_Seat
 * @covers \SkautDance\Events\Domain\Event\Event_Status
 */
final class Event_Hall_Service_Test extends TestCase {

	/**
	 * The events.
	 *
	 * @var In_Memory_Event_Repository
	 */
	private In_Memory_Event_Repository $events;

	/**
	 * The templates.
	 *
	 * @var In_Memory_Hall_Template_Repository
	 */
	private In_Memory_Hall_Template_Repository $templates;

	/**
	 * The event halls.
	 *
	 * @var In_Memory_Event_Hall_Repository
	 */
	private In_Memory_Event_Hall_Repository $halls;

	/**
	 * The event use cases.
	 *
	 * @var Event_Service
	 */
	private Event_Service $event_service;

	/**
	 * The template use cases.
	 *
	 * @var Hall_Template_Service
	 */
	private Hall_Template_Service $template_service;

	/**
	 * The service under test.
	 *
	 * @var Event_Hall_Service
	 */
	private Event_Hall_Service $service;

	/**
	 * Sets up the services.
	 */
	protected function setUp(): void {
		$clock                  = new Fixed_Clock( new DateTimeImmutable( '2027-01-01 10:00:00 UTC' ) );
		$this->events           = new In_Memory_Event_Repository();
		$this->templates        = new In_Memory_Hall_Template_Repository();
		$this->halls            = new In_Memory_Event_Hall_Repository( $this->events );
		$this->event_service    = new Event_Service( $this->events, $clock );
		$this->template_service = new Hall_Template_Service( $this->templates, $clock );
		$this->service          = new Event_Hall_Service( $this->events, $this->templates, $this->halls, $clock );
	}

	/**
	 * Tests the seat rows: enabled table seats with table and seat numbers, then standalone seats.
	 */
	public function test_seats(): void {
		$hall  = new Event_Hall( new Event_Id( 1 ), null, 'Hall', 1, Hall_Layout::from_array( Hall_Layout_Test::document() ), new DateTimeImmutable() );
		$seats = $hall->seats();

		$this->assertCount( $hall->layout->seat_count(), $seats, 'Exactly the sellable seats.' );
		$this->assertEquals( new Event_Seat( 't1:1', 't1', '1', 1, null, 'A' ), $seats[0], 'Custom seat label.' );
		$this->assertEquals( new Event_Seat( 't1:2', 't1', '1', 2, null, '2' ), $seats[1] );
		$this->assertNotContains( 't2:6', array_map( static fn( Event_Seat $seat ): string => $seat->key, $seats ), 'Disabled seats are not sellable.' );
		$this->assertEquals( new Event_Seat( 's1', 's1', null, null, 'A', '1' ), $seats[13], 'Standalone seat with its row.' );
		$this->assertCount( 14, array_unique( array_map( static fn( Event_Seat $seat ): string => $seat->key, $seats ) ) );
	}

	/**
	 * Tests assign, reload after a template change, and remove; each bumps the event version.
	 */
	public function test_assign_reload_and_remove(): void {
		$event    = $this->event_service->create( Event_Test::data() );
		$template = $this->template();

		$this->service->assign( $event, 1, $template );
		$hall = $this->halls->find( $event );
		$this->assertNotNull( $hall );
		$this->assertSame( 'Sokolovna', $hall->template_name );
		$this->assertSame( 2, $this->version( $event ) );

		$this->template_service->replace_layout( $template, 2, Hall_Layout::empty( 2000, 1500 ) );
		$this->assertSame( 14, $this->halls->find( $event )?->layout->seat_count(), 'A template change does not reach the event.' );

		$this->service->assign( $event, 2, $template );
		$this->assertSame( 0, $this->halls->find( $event )?->layout->seat_count(), 'Loading again copies the current template.' );
		$this->assertSame( 3, $this->halls->find( $event )->template_version );

		$this->service->remove( $event, 3 );
		$this->assertNull( $this->halls->find( $event ) );
		$this->assertSame( 4, $this->version( $event ) );
	}

	/**
	 * Tests that the hall is locked from Sales Open on, also after returning to Sales Paused.
	 */
	public function test_locked_after_sales_open(): void {
		$event = $this->event_service->create( Event_Test::data() );
		$this->event_service->change_status( $event, 1, Event_Status::Preparing );
		$this->service->assign( $event, 2, $this->template() );
		$this->event_service->change_status( $event, 3, Event_Status::Sales_Open );

		foreach ( array( fn() => $this->service->assign( $event, 4, $this->template() ), fn() => $this->service->remove( $event, 4 ) ) as $change ) {
			try {
				$change();
				$this->fail( 'Expected Event_Hall_Locked.' );
			} catch ( Event_Hall_Locked ) {
				$this->assertSame( 4, $this->version( $event ) );
			}
		}

		$this->event_service->change_status( $event, 4, Event_Status::Sales_Paused );
		$this->expectException( Event_Hall_Locked::class );
		$this->service->remove( $event, 5 );
	}

	/**
	 * Tests that a stale event version is refused and nothing changes.
	 */
	public function test_stale_version(): void {
		$event = $this->event_service->create( Event_Test::data() );
		$this->event_service->update( $event, 1, Event_Test::data( array( 'name' => 'Renamed' ) ) );

		$this->expectException( Concurrent_Modification::class );

		try {
			$this->service->assign( $event, 1, $this->template() );
		} finally {
			$this->assertNull( $this->halls->find( $event ) );
		}
	}

	/**
	 * Tests unknown events and templates.
	 */
	public function test_not_found(): void {
		$event = $this->event_service->create( Event_Test::data() );

		try {
			$this->service->assign( $event, 1, new Hall_Template_Id( 99 ) );
			$this->fail( 'Expected Not_Found for the template.' );
		} catch ( Not_Found ) {
			$this->assertSame( 1, $this->version( $event ) );
		}

		$this->expectException( Not_Found::class );
		$this->service->remove( new Event_Id( 99 ), 1 );
	}

	/**
	 * A template with the test document.
	 */
	private function template(): Hall_Template_Id {
		$id = $this->template_service->create( 'Sokolovna', '', 2000, 1500 );
		$this->template_service->replace_layout( $id, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		return $id;
	}

	/**
	 * The stored version of an event.
	 *
	 * @param Event_Id $event The event.
	 */
	private function version( Event_Id $event ): int {
		return $this->events->find( $event )->version ?? 0;
	}
}

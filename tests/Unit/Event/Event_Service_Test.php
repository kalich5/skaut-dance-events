<?php
/**
 * Contains the Event_Service_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Event;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Not_Deletable;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Event\Invalid_Event_Transition;

/**
 * Tests the event use cases.
 *
 * @covers \SkautDance\Events\Application\Event\Event_Service
 */
final class Event_Service_Test extends TestCase {

	/**
	 * The repository.
	 *
	 * @var In_Memory_Event_Repository
	 */
	private In_Memory_Event_Repository $events;

	/**
	 * The clock.
	 *
	 * @var Fixed_Clock
	 */
	private Fixed_Clock $clock;

	/**
	 * The service.
	 *
	 * @var Event_Service
	 */
	private Event_Service $service;

	/**
	 * Sets up the service.
	 */
	protected function setUp(): void {
		$this->events  = new In_Memory_Event_Repository();
		$this->clock   = new Fixed_Clock( new DateTimeImmutable( '2027-01-01 10:00:00 UTC' ) );
		$this->service = new Event_Service( $this->events, $this->clock );
	}

	/**
	 * Tests create, update and the version check.
	 */
	public function test_create_and_update(): void {
		$id               = $this->service->create( Event_Test::data() );
		$this->clock->now = $this->clock->now->modify( '+1 hour' );

		$this->service->update( $id, 1, Event_Test::data( array( 'name' => 'Renamed' ) ) );

		$event = $this->events->find( $id );
		$this->assertNotNull( $event );
		$this->assertSame( 'Renamed', $event->data->name );
		$this->assertSame( 2, $event->version );
		$this->assertEquals( $this->clock->now, $event->updated_at );
		$this->assertSame( Event_Status::Draft, $event->status );

		$this->expectException( Concurrent_Modification::class );
		$this->service->update( $id, 1, Event_Test::data() );
	}

	/**
	 * Tests status changes.
	 */
	public function test_change_status(): void {
		$id = $this->service->create( Event_Test::data() );

		$this->service->change_status( $id, 1, Event_Status::Preparing );
		$this->assertSame( Event_Status::Preparing, $this->events->find( $id )?->status );

		$this->expectException( Invalid_Event_Transition::class );
		$this->service->change_status( $id, 2, Event_Status::Archived );
	}

	/**
	 * Tests deletion before sales only.
	 */
	public function test_delete(): void {
		$deleted = $this->service->create( Event_Test::data() );
		$this->service->delete( $deleted, 1 );
		$this->assertNull( $this->events->find( $deleted ) );

		$selling = $this->service->create( Event_Test::data() );
		$this->service->change_status( $selling, 1, Event_Status::Preparing );
		$this->service->change_status( $selling, 2, Event_Status::Sales_Open );

		$this->expectException( Event_Not_Deletable::class );
		$this->service->delete( $selling, 3 );
	}

	/**
	 * Tests an unknown event.
	 */
	public function test_not_found(): void {
		$this->expectException( Not_Found::class );
		$this->service->change_status( new Event_Id( 42 ), 1, Event_Status::Preparing );
	}
}

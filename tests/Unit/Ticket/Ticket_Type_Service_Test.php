<?php
/**
 * Contains the Ticket_Type_Service_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit\Ticket;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Not_Found;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Ticket\Invalid_Ticket_Type;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Locked;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Hall\In_Memory_Event_Hall_Repository;
use SkautDance\Events\Tests\Unit\Hall\In_Memory_Hall_Template_Repository;

/**
 * Tests the ticket type use cases and the seat assignment rules.
 *
 * @covers \SkautDance\Events\Application\Ticket\Ticket_Type_Service
 */
final class Ticket_Type_Service_Test extends TestCase {

	/**
	 * The events.
	 *
	 * @var In_Memory_Event_Repository
	 */
	private In_Memory_Event_Repository $events;

	/**
	 * The ticket types.
	 *
	 * @var In_Memory_Ticket_Type_Repository
	 */
	private In_Memory_Ticket_Type_Repository $types;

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
	 * The service under test.
	 *
	 * @var Ticket_Type_Service
	 */
	private Ticket_Type_Service $service;

	/**
	 * Sets up the services.
	 */
	protected function setUp(): void {
		$clock                  = new Fixed_Clock( new DateTimeImmutable( '2027-01-01 10:00:00 UTC' ) );
		$templates              = new In_Memory_Hall_Template_Repository();
		$this->events           = new In_Memory_Event_Repository();
		$this->types            = new In_Memory_Ticket_Type_Repository( $this->events );
		$this->halls            = new In_Memory_Event_Hall_Repository( $this->events );
		$this->event_service    = new Event_Service( $this->events, $clock );
		$this->template_service = new Hall_Template_Service( $templates, $clock );
		$this->hall_service     = new Event_Hall_Service( $this->events, $templates, $this->halls, $clock );
		$this->service          = new Ticket_Type_Service( $this->events, $this->types, $this->halls, $clock );
	}

	/**
	 * Tests create, update and delete with versions.
	 */
	public function test_crud(): void {
		$event = $this->event_service->create( Event_Test::data() );
		$id    = $this->service->create( $event, Ticket_Type_Test::data() );

		$this->service->update( $id, 1, Ticket_Type_Test::data( array( 'name' => 'VIP' ) ) );
		$this->assertSame( 'VIP', $this->types->types[ $id->value() ]->data->name );
		$this->assertSame( 2, $this->types->types[ $id->value() ]->version );

		try {
			$this->service->update( $id, 1, Ticket_Type_Test::data() );
			$this->fail( 'A stale version must be refused.' );
		} catch ( Concurrent_Modification ) {
			$this->assertSame( 'VIP', $this->types->types[ $id->value() ]->data->name );
		}

		$this->service->delete( $id, 2 );
		$this->assertNull( $this->types->find( $id ) );
	}

	/**
	 * Tests that prices can change after sales opened, but deletion and the kind cannot.
	 */
	public function test_after_sales_open(): void {
		$event = $this->event_service->create( Event_Test::data() );
		$id    = $this->service->create( $event, Ticket_Type_Test::data() );
		$this->event_service->change_status( $event, 1, Event_Status::Preparing );
		$this->event_service->change_status( $event, 2, Event_Status::Sales_Open );

		$this->service->update( $id, 1, Ticket_Type_Test::data( array( 'price' => Ticket_Type_Test::czk( 300 ) ) ) );
		$this->assertSame( 30000, $this->types->types[ $id->value() ]->data->price->minor_amount() );
		$this->service->create( $event, Ticket_Type_Test::data( array( 'name' => 'Late' ) ) );
		$this->assertCount( 2, $this->types->for_event( $event ), 'Types can be added any time.' );

		foreach (
			array(
				fn() => $this->service->delete( $id, 2 ),
				fn() => $this->service->update(
					$id,
					2,
					Ticket_Type_Test::data(
						array(
							'kind'     => Ticket_Kind::Standing,
							'capacity' => 10,
						)
					)
				),
			) as $change
		) {
			try {
				$change();
				$this->fail( 'Expected a lock.' );
			} catch ( Ticket_Type_Locked ) {
				$this->assertNotNull( $this->types->find( $id ) );
			}
		}
	}

	/**
	 * Tests the assignment: stored per object, bumps the event version, kept on reload, refused after sales opened.
	 */
	public function test_assign(): void {
		$event    = $this->event_service->create( Event_Test::data() );
		$template = $this->template_service->create( 'Sokolovna', '', 2000, 1500 );
		$this->template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		$this->hall_service->assign( $event, 1, $template );
		$vip = $this->service->create( $event, Ticket_Type_Test::data( array( 'name' => 'VIP' ) ) );

		$this->service->assign( $event, 2, array( 't1' => $vip->value() ) );
		$this->assertSame( 3, $this->events->find( $event )?->version );
		$this->assertSame( array( 't1' => 8 ), $this->assigned( $event, $vip ) );

		$this->hall_service->assign( $event, 3, $template );
		$this->assertSame( array( 't1' => 8 ), $this->assigned( $event, $vip ), 'Reloading keeps the assignment by object ID.' );

		$this->service->assign( $event, 4, array() );
		$this->assertSame( array(), $this->assigned( $event, $vip ), 'Objects left out become unassigned.' );

		$this->event_service->change_status( $event, 5, Event_Status::Preparing );
		$this->event_service->change_status( $event, 6, Event_Status::Sales_Open );
		$this->expectException( Ticket_Type_Locked::class );
		$this->service->assign( $event, 7, array( 't1' => $vip->value() ) );
	}

	/**
	 * Tests the assignment validation.
	 */
	public function test_assign_validation(): void {
		$event    = $this->event_service->create( Event_Test::data() );
		$other    = $this->event_service->create( Event_Test::data() );
		$template = $this->template_service->create( 'Sokolovna', '', 2000, 1500 );
		$this->template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		$standing = $this->service->create(
			$event,
			Ticket_Type_Test::data(
				array(
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 10,
				)
			)
		);
		$foreign  = $this->service->create( $other, Ticket_Type_Test::data() );

		try {
			$this->service->assign( $event, 1, array() );
			$this->fail( 'An event without a hall has nothing to assign.' );
		} catch ( Not_Found ) {
			$this->addToAssertionCount( 1 );
		}

		$this->hall_service->assign( $event, 1, $template );
		$seated = $this->service->create( $event, Ticket_Type_Test::data() );

		$cases = array(
			'unknown_object' => array( 'x9' => $seated->value() ),
			'invalid_type'   => array( 't1' => $standing->value() ),
			'invalid_type '  => array( 't1' => $foreign->value() ),
		);

		foreach ( $cases as $code => $types ) {
			try {
				$this->service->assign( $event, 2, $types );
				$this->fail( 'Expected ' . $code );
			} catch ( Invalid_Ticket_Type $exception ) {
				$this->assertSame( trim( $code ), $exception->error_code );
			}
		}

		$this->expectException( Concurrent_Modification::class );
		$this->service->assign( $event, 1, array() );
	}

	/**
	 * Tests unknown events and types.
	 */
	public function test_not_found(): void {
		foreach (
			array(
				fn() => $this->service->create( new Event_Id( 99 ), Ticket_Type_Test::data() ),
				fn() => $this->service->update( new Ticket_Type_Id( 99 ), 1, Ticket_Type_Test::data() ),
				fn() => $this->service->delete( new Ticket_Type_Id( 99 ), 1 ),
				fn() => $this->service->assign( new Event_Id( 99 ), 1, array() ),
			) as $change
		) {
			try {
				$change();
				$this->fail( 'Expected Not_Found.' );
			} catch ( Not_Found ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	/**
	 * The number of seats per object assigned to a type.
	 *
	 * @param Event_Id       $event The event.
	 * @param Ticket_Type_Id $type  The type.
	 *
	 * @return array<string, int>
	 */
	private function assigned( Event_Id $event, Ticket_Type_Id $type ): array {
		$seats = array_filter( $this->halls->seats( $event ), static fn( Event_Seat $seat ): bool => $seat->ticket_type === $type->value() );

		return array_count_values( array_map( static fn( Event_Seat $seat ): string => $seat->object_id, $seats ) );
	}
}

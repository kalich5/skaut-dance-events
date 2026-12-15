<?php
/**
 * Contains the Ticket_Type_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use SkautDance\Events\Admin\Events_Screen;
use SkautDance\Events\Admin\Ticket_Type_Actions;
use SkautDance\Events\Admin\Ticket_Types_Section;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Domain\Ticket\Ticket_Type_Id;
use SkautDance\Events\Domain\Ticket\Ticket_Visibility;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\WordPress\Money_Formatter;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test as Ticket_Data;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests ticket types and the seat assignment in the database, their handlers and the edit screen.
 *
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0004_Ticket_Types
 * @covers \SkautDance\Events\Infrastructure\WordPress\Money_Formatter
 * @covers \SkautDance\Events\Admin\Ticket_Type_Actions
 * @covers \SkautDance\Events\Admin\Ticket_Types_Section
 */
final class Ticket_Type_Test extends WP_UnitTestCase {

	/**
	 * The events.
	 *
	 * @var Wpdb_Event_Repository
	 */
	private Wpdb_Event_Repository $events;

	/**
	 * The ticket types.
	 *
	 * @var Wpdb_Ticket_Type_Repository
	 */
	private Wpdb_Ticket_Type_Repository $types;

	/**
	 * The event halls.
	 *
	 * @var Wpdb_Event_Hall_Repository
	 */
	private Wpdb_Event_Hall_Repository $halls;

	/**
	 * The event use cases.
	 *
	 * @var Event_Service
	 */
	private Event_Service $event_service;

	/**
	 * The handlers.
	 *
	 * @var Ticket_Type_Actions
	 */
	private Ticket_Type_Actions $actions;

	/**
	 * An event with the test hall (version 2).
	 *
	 * @var Event_Id
	 */
	private Event_Id $event;

	/**
	 * Sets up an event manager and an event with a hall.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';

		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );

		$clock               = new WordPress_Clock();
		$templates           = new Wpdb_Hall_Template_Repository( $wpdb );
		$this->events        = new Wpdb_Event_Repository( $wpdb );
		$this->types         = new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() );
		$this->halls         = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$this->event_service = new Event_Service( $this->events, $clock );
		$this->actions       = new Ticket_Type_Actions( new Ticket_Type_Service( $this->events, $this->types, $this->halls, $clock ) );
		$this->event         = $this->event_service->create( Event_Test::data() );

		$template_service = new Hall_Template_Service( $templates, $clock );
		$template         = $template_service->create( 'Sokolovna', '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		( new Event_Hall_Service( $this->events, $templates, $this->halls, $clock ) )->assign( $this->event, 1, $template );
	}

	/**
	 * Tests a round trip of every field through the form, including NULL columns and exact prices.
	 */
	public function test_round_trip(): void {
		$url = $this->actions->save(
			$this->form(
				Ticket_Type_Actions::SAVE,
				0,
				0,
				array(
					'name'        => 'VIP',
					'description' => 'Front tables',
					'kind'        => 'seated',
					'price'       => '349,50',
					'table_price' => '2 500',
					'sales_start' => '2027-02-01T10:00',
					'visibility'  => 'hidden',
				)
			)
		);
		$this->assertStringContainsString( 'message=ticket_created', $url );

		$type = $this->types->for_event( $this->event )[0];
		$this->assertSame( 'VIP', $type->data->name );
		$this->assertSame( 34950, $type->data->price->minor_amount() );
		$this->assertSame( 250000, $type->data->table_price?->minor_amount() );
		$this->assertNull( $type->data->capacity );
		$this->assertNull( $type->data->sales_end );
		$this->assertEquals( new DateTimeImmutable( '2027-02-01 10:00', wp_timezone() ), $type->data->sales_start );
		$this->assertSame( Ticket_Visibility::Hidden, $type->data->visibility );
		$this->assertFalse( $type->data->active );

		$id = $type->id?->value() ?? 0;
		$this->actions->save(
			$this->form(
				Ticket_Type_Actions::SAVE,
				$id,
				1,
				array(
					'name'     => 'Standing',
					'kind'     => 'standing',
					'price'    => '200',
					'capacity' => '80',
					'active'   => '1',
				)
			)
		);
		$type = $this->types->find( new Ticket_Type_Id( $id ) );
		$this->assertNotNull( $type );
		$this->assertSame( Ticket_Kind::Standing, $type->data->kind );
		$this->assertNull( $type->data->table_price, 'Cleared columns become NULL again.' );
		$this->assertNull( $type->data->sales_start );
		$this->assertSame( 80, $type->data->capacity );
		$this->assertTrue( $type->data->active );
		$this->assertSame( 2, $type->version );
	}

	/**
	 * Tests the validation errors of the form; nothing is stored.
	 */
	public function test_invalid_form(): void {
		$cases = array(
			'error=invalid_amount&field=price'    => array( 'price' => '12.345' ),
			'error=required&field=price'          => array( 'price' => '' ),
			'error=required&field=name'           => array( 'name' => '' ),
			'error=required&field=capacity'       => array( 'kind' => 'standing' ),
			'error=invalid_number&field=capacity' => array(
				'kind'     => 'standing',
				'capacity' => '1.5',
			),
			'error=invalid_date&field=sales_end'  => array( 'sales_end' => '2027-02-30T10:00' ),
		);

		foreach ( $cases as $expected => $fields ) {
			$input = array_merge(
				array(
					'name'  => 'Standard',
					'price' => '350',
				),
				$fields
			);
			$this->assertStringContainsString( $expected, $this->actions->save( $this->form( Ticket_Type_Actions::SAVE, 0, 0, $input ) ) );
		}

		$this->assertSame( array(), $this->types->for_event( $this->event ) );
	}

	/**
	 * Tests the assignment: stored on the seat rows, cleared for standing and deleted types.
	 */
	public function test_assignment(): void {
		$vip      = $this->type( 'VIP' );
		$standard = $this->type( 'Standard' );
		$types    = array(
			't1' => (string) $vip->value(),
			't2' => (string) $standard->value(),
			's1' => '',
		);

		$this->assertStringContainsString( 'message=seats_assigned', $this->actions->assign( $this->assignment( 2, $types ) ) );
		$this->assertSame(
			array(
				't1' => $vip->value(),
				't2' => $standard->value(),
			),
			$this->assigned()
		);
		$this->assertSame( 3, $this->events->find( $this->event )?->version );

		$standing = array(
			'name'     => 'Standing',
			'kind'     => 'standing',
			'price'    => '100',
			'capacity' => '10',
		);
		$this->assertStringContainsString( 'message=ticket_updated', $this->actions->save( $this->form( Ticket_Type_Actions::SAVE, $standard->value(), 1, $standing ) ) );
		$this->assertSame( array( 't1' => $vip->value() ), $this->assigned(), 'A standing type loses its seats.' );

		$this->assertStringContainsString( 'message=ticket_deleted', $this->actions->delete( $this->form( Ticket_Type_Actions::DELETE, $vip->value(), 1 ) ) );
		$this->assertSame( array(), $this->assigned(), 'A deleted type loses its seats.' );
	}

	/**
	 * Tests that loading the hall again keeps the assignment of objects that still exist.
	 */
	public function test_reload_keeps_assignment(): void {
		$vip   = $this->type( 'VIP' );
		$types = array(
			't1' => (string) $vip->value(),
			's1' => (string) $vip->value(),
		);
		$this->actions->assign( $this->assignment( 2, $types ) );
		$event = $this->events->find( $this->event );
		$hall  = $this->halls->find( $this->event );
		$this->assertNotNull( $event );
		$this->assertNotNull( $hall );

		$this->halls->replace( $event, $hall, new DateTimeImmutable() );

		$this->assertSame(
			array(
				't1' => $vip->value(),
				's1' => $vip->value(),
			),
			$this->assigned()
		);
		$this->assertCount( 9, array_filter( $this->halls->seats( $this->event ), static fn( $seat ): bool => $vip->value() === $seat->ticket_type ) );
	}

	/**
	 * Tests that a failed assignment rolls back the seats and the version bump.
	 */
	public function test_failed_assignment_rolls_back(): void {
		global $wpdb;

		$vip = $this->type( 'VIP' );
		$this->actions->assign( $this->assignment( 2, array( 't1' => (string) $vip->value() ) ) );

		$break    = static fn( string $query ): string => str_contains( $query, 'SET ticket_type_id = ' . $vip->value() ) ? 'UPDATE sde_missing_table SET x = 1' : $query;
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors( true );
		$event    = $this->events->find( $this->event );
		$this->assertNotNull( $event );

		try {
			$this->halls->assign_types( $event, array( 't2' => $vip->value() ), new DateTimeImmutable() );
			$this->fail( 'Expected the assignment to fail.' );
		} catch ( RuntimeException ) {
			$this->addToAssertionCount( 1 );
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $suppress );
		}

		$this->assertSame( array( 't1' => $vip->value() ), $this->assigned(), 'The previous assignment stays.' );
		$this->assertSame( 3, $this->events->find( $this->event )?->version );
	}

	/**
	 * Tests the lock after sales opened: prices change, the rest is refused.
	 */
	public function test_locked_after_sales_open(): void {
		$vip = $this->type( 'VIP' );
		$this->actions->assign( $this->assignment( 2, array( 't1' => (string) $vip->value() ) ) );
		$this->event_service->change_status( $this->event, 3, Event_Status::Preparing );
		$this->event_service->change_status( $this->event, 4, Event_Status::Sales_Open );

		$price = array(
			'name'  => 'VIP',
			'price' => '400',
		);
		$this->assertStringContainsString( 'message=ticket_updated', $this->actions->save( $this->form( Ticket_Type_Actions::SAVE, $vip->value(), 1, $price ) ) );
		$this->assertStringContainsString( 'error=ticket_locked', $this->actions->delete( $this->form( Ticket_Type_Actions::DELETE, $vip->value(), 2 ) ) );
		$this->assertStringContainsString( 'error=ticket_locked', $this->actions->assign( $this->assignment( 5, array() ) ) );
		$this->assertSame( array( 't1' => $vip->value() ), $this->assigned() );

		$html = $this->render( '' );
		$this->assertStringContainsString( 'The seat assignment is locked because sales have opened.', $html );
		$this->assertStringNotContainsString( Ticket_Type_Actions::ASSIGN, $html );
		$this->assertStringNotContainsString( Ticket_Type_Actions::DELETE, $html );
	}

	/**
	 * Tests that a change checked against an old event status writes nothing.
	 */
	public function test_status_race(): void {
		$vip  = $this->type( 'VIP' );
		$type = $this->types->find( $vip );
		$this->assertNotNull( $type );
		$this->event_service->change_status( $this->event, 2, Event_Status::Preparing );

		try {
			$this->types->delete( $type, Event_Status::Draft );
			$this->fail( 'Expected a conflict.' );
		} catch ( Concurrent_Modification ) {
			$this->assertNotNull( $this->types->find( $vip ) );
		}
	}

	/**
	 * Tests that deleting the event removes its ticket types.
	 */
	public function test_event_deletion(): void {
		$vip = $this->type( 'VIP' );
		$this->event_service->delete( $this->event, 2 );

		$this->assertNull( $this->types->find( $vip ) );
	}

	/**
	 * Tests that the handlers need the capability and a nonce bound to the action, event and type.
	 */
	public function test_capability_and_nonce(): void {
		$vip  = $this->type( 'VIP' );
		$form = $this->form( Ticket_Type_Actions::DELETE, $vip->value(), 1 );

		try {
			$this->actions->delete( array_merge( $form, array( 'ticket_type' => '999' ) ) );
			$this->fail( 'A nonce for another type must be refused.' );
		} catch ( WPDieException ) {
			$this->assertNotNull( $this->types->find( $vip ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );
		$this->expectException( WPDieException::class );
		$this->actions->delete( $form );
	}

	/**
	 * Tests the sections of the edit screen.
	 */
	public function test_screen(): void {
		$html = $this->render( '' );
		$this->assertStringContainsString( 'No ticket types yet.', $html );
		$this->assertStringContainsString( '14 seats have no ticket type and are not for sale.', $html );

		$vip = $this->type( 'VIP' );
		$this->actions->assign( $this->assignment( 2, array( 't1' => (string) $vip->value() ) ) );
		$html = $this->render( (string) $vip->value() );

		$this->assertStringContainsString( '8 seats', $html );
		$this->assertStringContainsString( '6 seats have no ticket type', $html );
		$this->assertStringContainsString( 'Edit ticket type', $html );
		$this->assertStringContainsString( 'value="350.00"', $html );
		$this->assertMatchesRegularExpression( '/name="types\[t1\]".*?<option value="' . $vip->value() . '" selected/s', $html );
		$this->assertStringContainsString( 'Table 1', $html );
		$this->assertStringStartsWith( '350', Money_Formatter::format( Ticket_Data::czk( 350 ) ) );
	}

	/**
	 * An active seated type created through the form handler.
	 *
	 * @param string $name The name.
	 */
	private function type( string $name ): Ticket_Type_Id {
		$fields = array(
			'name'   => $name,
			'price'  => '350',
			'active' => '1',
		);
		$this->actions->save( $this->form( Ticket_Type_Actions::SAVE, 0, 0, $fields ) );

		foreach ( $this->types->for_event( $this->event ) as $type ) {
			if ( $name === $type->data->name && null !== $type->id ) {
				return $type->id;
			}
		}

		$this->fail( 'The type was not stored.' );
	}

	/**
	 * Form input with a nonce.
	 *
	 * @param string                $action  The form action.
	 * @param int                   $type    The ticket type ID, or 0.
	 * @param int                   $version The loaded version.
	 * @param array<string, string> $fields  The fields.
	 *
	 * @return array<string, string>
	 */
	private function form( string $action, int $type, int $version, array $fields = array() ): array {
		return array_merge(
			array(
				'_wpnonce'    => wp_create_nonce( Ticket_Type_Actions::nonce_action( $action, $this->event->value(), $type ) ),
				'event'       => (string) $this->event->value(),
				'ticket_type' => (string) $type,
				'version'     => (string) $version,
			),
			$fields
		);
	}

	/**
	 * Assignment form input.
	 *
	 * @param int                   $version The loaded event version.
	 * @param array<string, string> $types   The type per object ID.
	 *
	 * @return array<string, mixed>
	 */
	private function assignment( int $version, array $types ): array {
		return array_merge( $this->form( Ticket_Type_Actions::ASSIGN, 0, $version ), array( 'types' => $types ) );
	}

	/**
	 * The assigned type per object ID.
	 *
	 * @return array<string, int>
	 */
	private function assigned(): array {
		$types = array();

		foreach ( $this->halls->seats( $this->event ) as $seat ) {
			if ( null !== $seat->ticket_type ) {
				$types[ $seat->object_id ] = $seat->ticket_type;
			}
		}

		return $types;
	}

	/**
	 * The rendered edit screen of the event.
	 *
	 * @param string $ticket_type The edited type, or ''.
	 */
	private function render( string $ticket_type ): string {
		global $wpdb;

		$_GET                   = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
			'action'      => 'edit',
			'event'       => (string) $this->event->value(),
			'ticket_type' => $ticket_type,
		);
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=' . Events_Screen::SLUG;
		ob_start();
		( new Events_Screen( $this->events, $this->halls, new Wpdb_Hall_Template_Repository( $wpdb ), new Ticket_Types_Section( $this->types, $this->halls ) ) )->render();
		$_GET = array();

		return (string) ob_get_clean();
	}
}

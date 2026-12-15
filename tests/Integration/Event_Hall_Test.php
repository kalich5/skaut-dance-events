<?php
/**
 * Contains the Event_Hall_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use SkautDance\Events\Admin\Event_Hall_Actions;
use SkautDance\Events\Admin\Events_Screen;
use SkautDance\Events\Admin\Ticket_Types_Section;
use SkautDance\Events\Application\Concurrent_Modification;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Event_Hall;
use SkautDance\Events\Domain\Hall\Event_Seat;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Hall\Hall_Template_Id;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests the event hall snapshot in the database, its handlers and the Events screen.
 *
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository
 * @covers \SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository
 * @covers \SkautDance\Events\Infrastructure\Database\Migration_0003_Event_Halls
 * @covers \SkautDance\Events\Admin\Event_Hall_Actions
 * @covers \SkautDance\Events\Admin\Events_Screen
 * @covers \SkautDance\Events\Admin\Event_List_Table
 */
final class Event_Hall_Test extends WP_UnitTestCase {

	/**
	 * The events.
	 *
	 * @var Wpdb_Event_Repository
	 */
	private Wpdb_Event_Repository $events;

	/**
	 * The event halls.
	 *
	 * @var Wpdb_Event_Hall_Repository
	 */
	private Wpdb_Event_Hall_Repository $halls;

	/**
	 * The templates.
	 *
	 * @var Wpdb_Hall_Template_Repository
	 */
	private Wpdb_Hall_Template_Repository $templates;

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
	 * The handlers.
	 *
	 * @var Event_Hall_Actions
	 */
	private Event_Hall_Actions $actions;

	/**
	 * Sets up an event manager and the services.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );

		$clock                  = new WordPress_Clock();
		$this->events           = new Wpdb_Event_Repository( $wpdb );
		$this->templates        = new Wpdb_Hall_Template_Repository( $wpdb );
		$this->halls            = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$this->event_service    = new Event_Service( $this->events, $clock );
		$this->template_service = new Hall_Template_Service( $this->templates, $clock );
		$this->actions          = new Event_Hall_Actions( new Event_Hall_Service( $this->events, $this->templates, $this->halls, $clock ) );
	}

	/**
	 * Tests assigning a hall: the layout copy, the seat rows and the event version.
	 */
	public function test_assign(): void {
		$event    = $this->event();
		$template = $this->template();

		$this->assertStringContainsString( 'message=hall_assigned', $this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $template ) ) );

		$hall = $this->halls->find( $event );
		$this->assertNotNull( $hall );
		$this->assertSame( 'Sokolovna', $hall->template_name );
		$this->assertSame( 2, $hall->template_version );
		$this->assertEquals( Hall_Layout::from_array( Hall_Layout_Test::document() ), $hall->layout );
		$this->assertEquals( $hall->seats(), $this->halls->seats( $event ), 'The rows hold exactly the expanded seats.' );
		$this->assertCount( 14, $this->halls->seats( $event ) );
		$this->assertEquals( new Event_Seat( 's1', 's1', null, null, 'A', '1' ), $this->halls->seats( $event )[13], 'NULL columns stay NULL.' );
		$this->assertSame( 2, $this->events->find( $event )?->version );
	}

	/**
	 * Tests that template changes and deletion never reach the event, and that loading again replaces all seats.
	 */
	public function test_snapshot_is_independent(): void {
		$event    = $this->event();
		$template = $this->template();
		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $template ) );

		$document = Hall_Layout_Test::document();
		unset( $document['objects'][1] );
		$document['objects'] = array_values( $document['objects'] );
		$this->template_service->replace_layout( $template, 2, Hall_Layout::from_array( $document ) );
		$this->assertCount( 14, $this->halls->seats( $event ), 'A template change does not reach the event.' );
		$this->assertStringContainsString( 'The template has changed since it was copied.', $this->render( $event ) );

		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 2, $template ) );
		$keys = array_map( static fn( Event_Seat $seat ): string => $seat->key, $this->halls->seats( $event ) );
		$this->assertCount( 9, $keys, 'Loading again replaces the seats.' );
		$this->assertNotContains( 't2:1', $keys );

		$this->template_service->delete( $template, 3 );
		$this->assertCount( 9, $this->halls->seats( $event ), 'Deleting the template does not reach the event.' );
		$this->assertStringContainsString( 'Copied from &quot;Sokolovna&quot;', $this->render( $event ) );
	}

	/**
	 * Tests removing the hall.
	 */
	public function test_remove(): void {
		$event = $this->event();
		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $this->template() ) );

		$this->assertStringContainsString( 'message=hall_removed', $this->actions->remove( $this->form( Event_Hall_Actions::REMOVE, $event, 2 ) ) );
		$this->assertNull( $this->halls->find( $event ) );
		$this->assertSame( array(), $this->halls->seats( $event ) );
		$this->assertSame( 3, $this->events->find( $event )?->version );
	}

	/**
	 * Tests that the hall is locked from Sales Open on and the screen says so.
	 */
	public function test_locked_after_sales_open(): void {
		$event    = $this->event();
		$template = $this->template();
		$this->event_service->change_status( $event, 1, Event_Status::Preparing );
		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 2, $template ) );
		$this->event_service->change_status( $event, 3, Event_Status::Sales_Open );

		$this->assertStringContainsString( 'error=hall_locked', $this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 4, $template ) ) );
		$this->assertStringContainsString( 'error=hall_locked', $this->actions->remove( $this->form( Event_Hall_Actions::REMOVE, $event, 4 ) ) );
		$this->assertCount( 14, $this->halls->seats( $event ) );
		$this->assertSame( 4, $this->events->find( $event )?->version );

		$html = $this->render( $event );
		$this->assertStringContainsString( 'The hall is locked because sales have opened.', $html );
		$this->assertStringNotContainsString( Event_Hall_Actions::ASSIGN, $html );
	}

	/**
	 * Tests that a stale version or a status change in the meantime writes nothing.
	 */
	public function test_stale_view_writes_nothing(): void {
		global $wpdb;

		$event    = $this->event();
		$template = $this->template();
		$this->event_service->update( $event, 1, Event_Test::data( array( 'name' => 'Renamed' ) ) );

		$this->assertStringContainsString( 'error=conflict', $this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $template ) ) );
		$this->assertNull( $this->halls->find( $event ) );

		// The status moves on between loading and writing: the conditional version bump refuses it.
		$loaded = $this->events->find( $event );
		$this->assertNotNull( $loaded );
		$this->event_service->change_status( $event, 2, Event_Status::Preparing );
		$this->event_service->change_status( $event, 3, Event_Status::Sales_Open );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: pretend the version did not move.
		$wpdb->update( $wpdb->prefix . 'sd_events', array( 'version' => 2 ), array( 'id' => $event->value() ) );

		try {
			$this->halls->replace( $loaded, null, new DateTimeImmutable() );
			$this->fail( 'Expected a conflict.' );
		} catch ( Concurrent_Modification ) {
			$this->assertSame( 2, $this->events->find( $event )?->version );
		}
	}

	/**
	 * Tests that a failed seat insert rolls back the whole replacement, the version bump included.
	 */
	public function test_failed_seat_insert_rolls_back(): void {
		global $wpdb;

		$event    = $this->event();
		$template = $this->template();
		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $template ) );
		$this->template_service->replace_layout( $template, 2, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		$break    = static fn( string $query ): string => str_starts_with( $query, 'INSERT INTO `' . $wpdb->prefix . 'sd_event_seats`' ) ? 'INSERT INTO sde_missing_table VALUES (1)' : $query;
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors( true );
		$stored   = $this->events->find( $event );
		$hall     = $this->templates->find( $template );
		$this->assertNotNull( $stored );
		$this->assertNotNull( $hall );

		try {
			$this->halls->replace( $stored, Event_Hall::from_template( $event, $hall, new DateTimeImmutable() ), new DateTimeImmutable() );
			$this->fail( 'Expected the seat insert to fail.' );
		} catch ( RuntimeException ) {
			$this->assertSame( 2, $this->halls->find( $event )?->template_version, 'The previous hall stays.' );
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $suppress );
		}

		$this->assertCount( 14, $this->halls->seats( $event ), 'The previous seats stay.' );
		$this->assertSame( 2, $this->events->find( $event )?->version, 'The version bump was rolled back.' );
	}

	/**
	 * Tests that deleting an event removes its hall and seats.
	 */
	public function test_event_deletion_removes_hall(): void {
		$event = $this->event();
		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $this->template() ) );

		$this->event_service->delete( $event, 2 );

		$this->assertNull( $this->halls->find( $event ) );
		$this->assertSame( array(), $this->halls->seats( $event ) );
	}

	/**
	 * Tests unknown templates and events.
	 */
	public function test_not_found(): void {
		$event = $this->event();

		$this->assertStringContainsString( 'error=template_not_found', $this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, new Hall_Template_Id( 999999 ) ) ) );
		$this->assertStringContainsString( 'error=template_not_found', $this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1 ) ) );
		$this->assertStringContainsString( 'error=not_found', $this->actions->remove( $this->form( Event_Hall_Actions::REMOVE, new Event_Id( 999999 ), 1 ) ) );
		$this->assertSame( 1, $this->events->find( $event )?->version );
	}

	/**
	 * Tests that the handlers need the capability and a nonce bound to the action and event.
	 */
	public function test_capability_and_nonce(): void {
		$event = $this->event();
		$other = $this->event();
		$form  = $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $this->template() );

		try {
			$this->actions->assign( array_merge( $form, array( 'event' => (string) $other->value() ) ) );
			$this->fail( 'A nonce for another event must be refused.' );
		} catch ( WPDieException ) {
			$this->assertNull( $this->halls->find( $other ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );
		$this->expectException( WPDieException::class );
		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1 ) );
	}

	/**
	 * Tests the hall section on the edit screen and the hall column of the list.
	 */
	public function test_screen(): void {
		$event = $this->event();
		$html  = $this->render( $event );
		$this->assertStringContainsString( 'Create a hall template first.', $html );

		$this->actions->assign( $this->form( Event_Hall_Actions::ASSIGN, $event, 1, $this->template() ) );
		$html = $this->render( $event );

		$this->assertStringContainsString( '<svg class="sde-hall-preview"', $html );
		$this->assertStringContainsString( '14 seats, 2 tables', $html );
		$this->assertStringContainsString( 'Load again from template', $html );
		$this->assertStringContainsString( 'name="version" value="2"', $html );
		$this->assertStringContainsString( Event_Hall_Actions::REMOVE, $html );
		$this->assertStringContainsString( 'Sokolovna (14 seats)', $this->render( null ) );
	}

	/**
	 * A new event in Draft.
	 */
	private function event(): Event_Id {
		return $this->event_service->create( Event_Test::data() );
	}

	/**
	 * A template with the test document (version 2).
	 */
	private function template(): Hall_Template_Id {
		$id = $this->template_service->create( 'Sokolovna', '', 2000, 1500 );
		$this->template_service->replace_layout( $id, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );

		return $id;
	}

	/**
	 * Valid form input with a nonce.
	 *
	 * @param string                $action   The form action.
	 * @param Event_Id              $event    The event.
	 * @param int                   $version  The loaded event version.
	 * @param Hall_Template_Id|null $template The template.
	 *
	 * @return array<string, string>
	 */
	private function form( string $action, Event_Id $event, int $version, ?Hall_Template_Id $template = null ): array {
		return array(
			'_wpnonce' => wp_create_nonce( Event_Hall_Actions::nonce_action( $action, $event->value() ) ),
			'event'    => (string) $event->value(),
			'version'  => (string) $version,
			'template' => null === $template ? '' : (string) $template->value(),
		);
	}

	/**
	 * The rendered edit screen of an event, or the list.
	 *
	 * @param Event_Id|null $event The event, or null for the list.
	 */
	private function render( ?Event_Id $event ): string {
		$_GET                   = null === $event ? array() : array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
			'action' => 'edit',
			'event'  => (string) $event->value(),
		);
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=' . Events_Screen::SLUG;
		ob_start();
		global $wpdb;

		( new Events_Screen( $this->events, $this->halls, $this->templates, new Ticket_Types_Section( new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() ), $this->halls ) ) )->render();
		$_GET = array();

		return (string) ob_get_clean();
	}
}

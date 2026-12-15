<?php
/**
 * Contains the Event_Admin_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use DateTimeImmutable;
use SkautDance\Events\Admin\Event_Actions;
use SkautDance\Events\Admin\Events_Screen;
use SkautDance\Events\Admin\Ticket_Types_Section;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Lifecycle\Role_Installer;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests the event form handlers and the Events screen.
 *
 * @covers \SkautDance\Events\Admin\Event_Actions
 * @covers \SkautDance\Events\Admin\Events_Screen
 * @covers \SkautDance\Events\Admin\Event_List_Table
 */
final class Event_Admin_Test extends WP_UnitTestCase {

	/**
	 * The repository.
	 *
	 * @var Wpdb_Event_Repository
	 */
	private Wpdb_Event_Repository $events;

	/**
	 * The form handlers.
	 *
	 * @var Event_Actions
	 */
	private Event_Actions $actions;

	/**
	 * Sets up an event manager in Prague time.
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
		update_option( 'timezone_string', 'Europe/Prague' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );

		$this->events  = new Wpdb_Event_Repository( $wpdb );
		$this->actions = new Event_Actions( new Event_Service( $this->events, new WordPress_Clock() ) );
	}

	/**
	 * Tests creating an event; times are entered in the site timezone.
	 */
	public function test_create(): void {
		$url = $this->actions->save( $this->form( Event_Actions::SAVE, 0 ) );

		$this->assertSame( 'created', $this->arg( $url, 'message' ) );
		$event = $this->events->find( new Event_Id( (int) $this->arg( $url, 'event' ) ) );
		$this->assertNotNull( $event );
		$this->assertSame( 'Ples', $event->data->name );
		$this->assertSame( Event_Status::Draft, $event->status );
		$this->assertSame( ( new DateTimeImmutable( '2027-03-01 18:00:00 UTC' ) )->getTimestamp(), $event->data->starts_at->getTimestamp() );
		$this->assertNull( $event->data->sales_start );
		$this->assertTrue( $event->data->auto_cancel_unpaid );
		$this->assertSame( 12, $event->data->max_tickets );
	}

	/**
	 * Tests that invalid input is refused, reported by field and kept for the form.
	 *
	 * @dataProvider invalid_input
	 *
	 * @param array<string, string> $input The changed fields.
	 * @param string                $field The expected field.
	 * @param string                $error The expected error code.
	 */
	public function test_invalid_input( array $input, string $field, string $error ): void {
		$url = $this->actions->save( array_merge( $this->form( Event_Actions::SAVE, 0 ), $input ) );

		$this->assertSame( $error, $this->arg( $url, 'error' ) );
		$this->assertSame( $field, $this->arg( $url, 'field' ) );
		$this->assertSame( 0, $this->events->count( null ) );
		$kept = get_transient( Event_Actions::FORM_TRANSIENT . get_current_user_id() );
		$this->assertIsArray( $kept );
		$this->assertSame( 'Sokolovna', $kept['venue'] );
	}

	/**
	 * Invalid form input.
	 *
	 * @return array<string, array{array<string, string>, string, string}>
	 */
	public static function invalid_input(): array {
		return array(
			'no name'      => array( array( 'name' => '' ), 'name', 'required' ),
			'no start'     => array( array( 'starts_at' => '' ), 'starts_at', 'required' ),
			'no such day'  => array( array( 'starts_at' => '2027-02-30T19:00' ), 'starts_at', 'invalid_date' ),
			'garbage date' => array( array( 'ends_at' => 'tomorrow' ), 'ends_at', 'invalid_date' ),
			'end first'    => array( array( 'ends_at' => '2027-03-01T18:00' ), 'ends_at', 'before_start' ),
		);
	}

	/**
	 * Tests that a stale form does not overwrite a newer change.
	 */
	public function test_update_conflict(): void {
		$id    = $this->create();
		$input = array_merge( $this->form( Event_Actions::SAVE, $id ), array( 'name' => 'Renamed' ) );

		$this->assertSame( 'updated', $this->arg( $this->actions->save( $input ), 'message' ) );
		$this->assertSame( 'conflict', $this->arg( $this->actions->save( $input ), 'error' ), 'The same version again is stale.' );
		$this->assertSame( 2, $this->events->find( new Event_Id( $id ) )?->version );
	}

	/**
	 * Tests allowed and forbidden status changes.
	 */
	public function test_change_status(): void {
		$id = $this->create();

		$url = $this->actions->change_status( array_merge( $this->form( Event_Actions::STATUS, $id ), array( 'status' => 'preparing' ) ) );
		$this->assertSame( 'status', $this->arg( $url, 'message' ) );

		$url = $this->actions->change_status( array_merge( $this->form( Event_Actions::STATUS, $id, 2 ), array( 'status' => 'archived' ) ) );
		$this->assertSame( 'forbidden', $this->arg( $url, 'error' ) );

		$url = $this->actions->change_status( array_merge( $this->form( Event_Actions::STATUS, $id, 2 ), array( 'status' => 'sold_out' ) ) );
		$this->assertSame( 'forbidden', $this->arg( $url, 'error' ) );
		$this->assertSame( Event_Status::Preparing, $this->events->find( new Event_Id( $id ) )?->status );
	}

	/**
	 * Tests that only events before sales can be deleted.
	 */
	public function test_delete(): void {
		$id = $this->create();
		$this->actions->change_status( array_merge( $this->form( Event_Actions::STATUS, $id ), array( 'status' => 'preparing' ) ) );
		$this->actions->change_status( array_merge( $this->form( Event_Actions::STATUS, $id, 2 ), array( 'status' => 'sales_open' ) ) );

		$this->assertSame( 'forbidden', $this->arg( $this->actions->delete( $this->form( Event_Actions::DELETE, $id, 3 ) ), 'error' ) );
		$this->assertNotNull( $this->events->find( new Event_Id( $id ) ) );

		$draft = $this->create();
		$this->assertSame( 'deleted', $this->arg( $this->actions->delete( $this->form( Event_Actions::DELETE, $draft ) ), 'message' ) );
		$this->assertNull( $this->events->find( new Event_Id( $draft ) ) );
	}

	/**
	 * Tests that a nonce for another event or action is refused.
	 */
	public function test_nonce_is_bound_to_action_and_event(): void {
		$id                = $this->create();
		$input             = $this->form( Event_Actions::DELETE, $id );
		$input['_wpnonce'] = wp_create_nonce( Event_Actions::nonce_action( Event_Actions::DELETE, $id + 1 ) );

		$this->expectException( WPDieException::class );
		$this->actions->delete( $input );
	}

	/**
	 * Tests that users without the capability are refused before anything changes.
	 */
	public function test_capability_is_required(): void {
		$id = $this->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );

		try {
			$this->actions->delete( $this->form( Event_Actions::DELETE, $id ) );
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException ) {
			$this->assertNotNull( $this->events->find( new Event_Id( $id ) ) );
		}
	}

	/**
	 * Tests the list, with escaped names and status filters.
	 */
	public function test_render_list(): void {
		$this->create( 'Tom & Jerry "<b>Ball</b>"' );
		set_current_screen( 'toplevel_page_' . Events_Screen::SLUG );

		$html = $this->render( array() );

		$this->assertStringContainsString( 'Tom &amp; Jerry &quot;Ball&quot;', $html, 'Tags are stripped on input, the rest is escaped on output.' );
		$this->assertStringNotContainsString( '<b>Ball', $html );
		$this->assertStringContainsString( 'status=preparing', $html );
	}

	/**
	 * Tests the edit form with the allowed next statuses only.
	 */
	public function test_render_edit_form(): void {
		$id   = $this->create();
		$html = $this->render(
			array(
				'action' => 'edit',
				'event'  => (string) $id,
			)
		);

		$this->assertStringContainsString( 'value="2027-03-01T19:00"', $html, 'Shown in the site timezone.' );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringContainsString( 'value="preparing"', $html );
		$this->assertStringNotContainsString( 'value="sales_open"', $html );
	}

	/**
	 * Tests that the screen refuses users without the capability.
	 */
	public function test_render_requires_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_viewer' ) ) );

		$this->expectException( WPDieException::class );
		$this->screen()->render();
	}

	/**
	 * Creates a Draft event through the form handler.
	 *
	 * @param string $name The name.
	 */
	private function create( string $name = 'Ples' ): int {
		$input         = $this->form( Event_Actions::SAVE, 0 );
		$input['name'] = $name;

		return (int) $this->arg( $this->actions->save( $input ), 'event' );
	}

	/**
	 * Valid form input with a nonce.
	 *
	 * @param string $action  The form action.
	 * @param int    $id      The event ID.
	 * @param int    $version The loaded version.
	 *
	 * @return array<string, string>
	 */
	private function form( string $action, int $id, int $version = 1 ): array {
		return array(
			'event'              => (string) $id,
			'version'            => (string) $version,
			'_wpnonce'           => wp_create_nonce( Event_Actions::nonce_action( $action, $id ) ),
			'name'               => 'Ples',
			'venue'              => 'Sokolovna',
			'notes'              => '',
			'starts_at'          => '2027-03-01T19:00',
			'ends_at'            => '2027-03-02T02:00',
			'sales_start'        => '',
			'sales_end'          => '',
			'auto_cancel_unpaid' => '1',
			'max_tickets'        => '12',
		);
	}

	/**
	 * A query argument of a redirect URL.
	 *
	 * @param string $url  The URL.
	 * @param string $name The argument.
	 */
	private function arg( string $url, string $name ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		return is_string( $args[ $name ] ?? null ) ? $args[ $name ] : '';
	}

	/**
	 * Renders the screen with query arguments.
	 *
	 * @param array<string, string> $query The query arguments.
	 */
	private function render( array $query ): string {
		$_GET                   = $query; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request.
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=' . Events_Screen::SLUG;
		ob_start();
		$this->screen()->render();
		$_GET = array();

		return (string) ob_get_clean();
	}

	/**
	 * The Events screen on the current site.
	 */
	private function screen(): Events_Screen {
		global $wpdb;

		$halls = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );

		return new Events_Screen( $this->events, $halls, new Wpdb_Hall_Template_Repository( $wpdb ), new Ticket_Types_Section( new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() ), $halls ) );
	}
}

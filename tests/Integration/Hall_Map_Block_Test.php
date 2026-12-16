<?php
/**
 * Contains the Hall_Map_Block_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Domain\Event\Event_Id;
use SkautDance\Events\Domain\Event\Event_Status;
use SkautDance\Events\Domain\Hall\Hall_Layout;
use SkautDance\Events\Domain\Ticket\Ticket_Kind;
use SkautDance\Events\Frontend\Hall_Map_Block;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Tests\Unit\Event\Event_Test;
use SkautDance\Events\Tests\Unit\Hall\Hall_Layout_Test;
use SkautDance\Events\Tests\Unit\Ticket\Ticket_Type_Test;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Tests the public hall map block as WordPress renders it.
 *
 * @covers \SkautDance\Events\Frontend\Hall_Map_Block
 * @covers \SkautDance\Events\Frontend\Hall_Map_Svg
 * @covers \SkautDance\Events\Frontend\Templates
 * @covers \SkautDance\Events\Application\Frontend\Public_Hall_Map
 */
final class Hall_Map_Block_Test extends WP_UnitTestCase {

	private const NAME = 'skaut-dance-events/hall-map';

	/**
	 * The events.
	 *
	 * @var Wpdb_Event_Repository
	 */
	private Wpdb_Event_Repository $events;

	/**
	 * The event use cases.
	 *
	 * @var Event_Service
	 */
	private Event_Service $event_service;

	/**
	 * An event with the test hall and an escaped-name type on table t1, not public yet.
	 *
	 * @var Event_Id
	 */
	private Event_Id $event;

	/**
	 * A theme folder for overrides, removed after the test.
	 *
	 * @var string
	 */
	private string $theme = '';

	/**
	 * The theme path before the override test.
	 *
	 * @var mixed
	 */
	private mixed $stylesheet_path = null;

	/**
	 * Sets up an event with a hall and types.
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		$clock               = new WordPress_Clock();
		$templates           = new Wpdb_Hall_Template_Repository( $wpdb );
		$halls               = new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() );
		$types               = new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() );
		$this->events        = new Wpdb_Event_Repository( $wpdb );
		$this->event_service = new Event_Service( $this->events, $clock );
		$this->event         = $this->event_service->create( Event_Test::data( array( 'name' => 'Secret <b>Ball</b>' ) ) );

		$template_service = new Hall_Template_Service( $templates, $clock );
		$template         = $template_service->create( 'Sokolovna', '', 2000, 1500 );
		$template_service->replace_layout( $template, 1, Hall_Layout::from_array( Hall_Layout_Test::document() ) );
		( new Event_Hall_Service( $this->events, $templates, $halls, $clock ) )->assign( $this->event, 1, $template );

		$service = new Ticket_Type_Service( $this->events, $types, $halls, $clock );
		$type    = $service->create(
			$this->event,
			Ticket_Type_Test::data(
				array(
					'name'        => '<script>alert(1)</script>',
					'table_price' => Ticket_Type_Test::czk( 2500 ),
				)
			)
		);
		$service->create(
			$this->event,
			Ticket_Type_Test::data(
				array(
					'name'     => 'Standing',
					'kind'     => Ticket_Kind::Standing,
					'capacity' => 50,
				)
			)
		);
		$service->assign( $this->event, 2, array( 't1' => $type->value() ) );
	}

	/**
	 * Removes the theme override folder.
	 */
	public function tear_down(): void {
		if ( '' !== $this->theme ) {
			$GLOBALS['wp_stylesheet_path'] = $this->stylesheet_path; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the core cache.
			$this->rmdir( $this->theme );
			$this->delete_folders( $this->theme );
		}

		parent::tear_down();
	}

	/**
	 * Tests the registration: one dynamic block, no shortcode (ADR-0015).
	 */
	public function test_registered_without_shortcode(): void {
		global $shortcode_tags;

		$block = WP_Block_Type_Registry::get_instance()->get_registered( self::NAME );
		$this->assertNotNull( $block );
		$this->assertTrue( $block->is_dynamic() );
		$this->assertSame( 'integer', $block->attributes['event']['type'] ?? null );
		$this->assertSame( array(), array_filter( array_keys( (array) $shortcode_tags ), static fn( string $tag ): bool => str_contains( $tag, 'skaut' ) || str_contains( $tag, 'sde' ) ) );
	}

	/**
	 * Tests that a non-public, unknown or missing event shows only the "not available" message.
	 */
	public function test_not_public_reveals_nothing(): void {
		$this->status( Event_Status::Preparing );

		foreach ( array( $this->render( $this->event->value() ), $this->render( 999999 ), do_blocks( '<!-- wp:' . self::NAME . ' /-->' ) ) as $output ) {
			$this->assertStringContainsString( 'This event is not available.', $output );
			$this->assertStringNotContainsString( 'Secret', $output );
			$this->assertStringNotContainsString( '<svg', $output );
		}
	}

	/**
	 * Tests the rendered map: seat states, prices, sales message and escaping.
	 */
	public function test_renders_map(): void {
		$this->status( Event_Status::Preparing );
		$this->status( Event_Status::Sales_Open );

		$output = $this->render( $this->event->value() );

		$this->assertMatchesRegularExpression( '/class="(?=[^"]*\bwp-block-skaut-dance-events-hall-map\b)(?=[^"]*\bsde-hall-map\b)/', $output );
		$this->assertStringContainsString( 'Tickets are on sale.', $output );
		$this->assertStringContainsString( '<svg class="sde-hall-map__svg"', $output );
		$this->assertMatchesRegularExpression( '/sde-hall-map__seat--available" data-state="available" data-seat="t1:1"/', $output );
		$this->assertMatchesRegularExpression( '/data-state="unavailable" data-seat="t2:1"/', $output, 'A seat without a type is not for sale.' );
		$this->assertStringNotContainsString( 'data-seat="t2:6"', $output, 'Disabled seats are not drawn.' );
		$this->assertStringContainsString( '350', $output );
		$this->assertStringContainsString( '8 seats', $output );
		$this->assertStringNotContainsString( '<script>alert(1)', $output );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)', $output );
		$this->assertStringNotContainsString( '<b>Ball</b>', $output );

		// Selection while sales are open (ADR-0023).
		$this->assertStringContainsString( 'role="group"', $output, 'Seat buttons are not hidden inside an image.' );
		$this->assertStringContainsString( 'arrow keys', $output, 'The map says how to use it by keyboard.' );
		$this->assertStringContainsString( 'data-label="Available"', $output, 'Cells name their column for the card layout.' );
		$this->assertMatchesRegularExpression( '/data-seat="t1:1" role="button" tabindex="0" aria-pressed="false" aria-disabled="false" aria-label="Table 1, seat A – &lt;script&gt;/', $output );
		$this->assertStringNotContainsString( 'data-seat="t2:1" role=', $output, 'A seat that is not for sale is no button.' );
		$this->assertMatchesRegularExpression( '/<g class="sde-hall-map__table-button" data-table="t1" role="button" tabindex="0" aria-label="Whole table 1, [^"]*CZK">/', $output );
		$this->assertStringNotContainsString( 'data-table="t2"', $output, 't2 has no type with a table price.' );
		$this->assertStringContainsString( 'data-event="' . $this->event->value() . '"', $output );
		$this->assertStringContainsString( 'data-api="' . esc_attr( esc_url_raw( rest_url( 'skaut-dance-events/v1' ) ) ) . '"', $output );
		$this->assertStringContainsString( '<section class="sde-hall-map__cart" hidden', $output );
		$this->assertStringContainsString( 'role="status"', $output );
		$this->assertMatchesRegularExpression( '/class="sde-hall-map__add" data-type="\d+" data-name="Standing"/', $output );
		$this->assertStringContainsString( 'sde-hall-map__swatch--selected', $output );
		$this->assertMatchesRegularExpression( '/<form id="sde-checkout-\d+" class="sde-hall-map__checkout" hidden novalidate>/', $output );
		$this->assertMatchesRegularExpression( '/name="email" type="email" autocomplete="email"/', $output );
		$this->assertStringContainsString( 'name="consent" type="checkbox" required', $output );
		$this->assertStringContainsString( 'sde-hall-map__confirmation', $output );

		$this->status( Event_Status::Sales_Paused );
		$paused = $this->render( $this->event->value() );
		$this->assertStringContainsString( 'Ticket sales are paused.', $paused );
		$this->assertStringNotContainsString( 'data-state="available"', $paused );
		$this->assertStringContainsString( 'role="img"', $paused );
		foreach ( array( 'role="button"', 'sde-hall-map__cart', 'data-api=', 'sde-hall-map__add', 'swatch--selected', 'sde-hall-map__checkout' ) as $selection ) {
			$this->assertStringNotContainsString( $selection, $paused, 'Read-only without open sales.' );
		}
	}

	/**
	 * Tests that a theme template replaces the plugin's.
	 */
	public function test_theme_template_override(): void {
		$this->theme           = get_temp_dir() . 'sde-theme-' . wp_generate_password( 8, false );
		$this->stylesheet_path = $GLOBALS['wp_stylesheet_path'] ?? null;
		wp_mkdir_p( $this->theme . '/skaut-dance-events' );
		file_put_contents( $this->theme . '/skaut-dance-events/unavailable.php', '<p class="theme-unavailable"><?php echo esc_html( $args[\'message\'] ); ?></p>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$theme = $this->theme;
		// locate_template() reads the cached path since WordPress 6.4; older code paths use the filter.
		$GLOBALS['wp_stylesheet_path'] = $theme; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Test override.
		add_filter( 'stylesheet_directory', static fn(): string => $theme );

		$this->assertSame( '<p class="theme-unavailable">This event is not available.</p>', trim( $this->render( 999999 ) ) );
	}

	/**
	 * Tests the label filter; a non-string keeps the default.
	 */
	public function test_labels_filter(): void {
		$this->status( Event_Status::Preparing );
		$this->status( Event_Status::Sales_Open );
		add_filter(
			Hall_Map_Block::LABELS_FILTER,
			static fn(): array => array(
				'available'   => 'Volno <i>',
				'unavailable' => 42,
			)
		);

		$output = $this->render( $this->event->value() );
		$this->assertStringContainsString( 'Volno &lt;i&gt;', $output );
		$this->assertStringContainsString( 'Not available', $output );
	}

	/**
	 * Tests the event list for the block editor: only for people who can edit posts, without archived events.
	 */
	public function test_editor_data(): void {
		global $wpdb;

		$block = new Hall_Map_Block( SKAUT_DANCE_EVENTS_FILE, new Public_Hall_Map( $this->events, new Wpdb_Event_Hall_Repository( $wpdb, new Savepoint_Transaction() ), new Wpdb_Ticket_Type_Repository( $wpdb, new Savepoint_Transaction() ), new WordPress_Clock(), new Wpdb_Reservation_Repository( $wpdb, new Savepoint_Transaction() ) ), $this->events );
		wp_deregister_script( Hall_Map_Block::EDITOR_HANDLE );
		wp_register_script( Hall_Map_Block::EDITOR_HANDLE, 'https://example.org/editor.js', array(), '1', true );
		$archived = $this->event_service->create( Event_Test::data( array( 'name' => 'Old Ball' ) ) );
		foreach ( array( Event_Status::Preparing, Event_Status::Sales_Open, Event_Status::Closed, Event_Status::Archived ) as $status ) {
			$this->event_service->change_status( $archived, (int) $this->events->find( $archived )?->version, $status );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$block->editor_data();
		$this->assertFalse( wp_scripts()->get_data( Hall_Map_Block::EDITOR_HANDLE, 'before' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$block->editor_data();
		$data = implode( '', (array) wp_scripts()->get_data( Hall_Map_Block::EDITOR_HANDLE, 'before' ) );
		$this->assertStringContainsString( '"id":' . $this->event->value(), $data );
		$this->assertStringNotContainsString( 'Old Ball', $data );
		$this->assertStringNotContainsString( '<b>', $data, 'The JSON is safe inside a script tag.' );
	}

	/**
	 * The block output for an event ID, as WordPress renders it.
	 *
	 * @param int $event The event ID.
	 */
	private function render( int $event ): string {
		return do_blocks( '<!-- wp:' . self::NAME . ' {"event":' . $event . '} /-->' );
	}

	/**
	 * Moves the event to a status.
	 *
	 * @param Event_Status $status The target status.
	 */
	private function status( Event_Status $status ): void {
		$this->event_service->change_status( $this->event, (int) $this->events->find( $this->event )?->version, $status );
	}
}

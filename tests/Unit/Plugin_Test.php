<?php
/**
 * Contains the Plugin_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SkautDance\Events\Admin\Admin_Hooks;
use SkautDance\Events\Admin\Checkin_Actions;
use SkautDance\Events\Admin\Checkin_Screen;
use SkautDance\Events\Admin\Demo_Actions;
use SkautDance\Events\Admin\Event_Actions;
use SkautDance\Events\Admin\Event_Hall_Actions;
use SkautDance\Events\Admin\Events_Screen;
use SkautDance\Events\Admin\Export_Actions;
use SkautDance\Events\Admin\Hall_Editor_Assets;
use SkautDance\Events\Admin\Hall_Template_Actions;
use SkautDance\Events\Admin\Halls_Screen;
use SkautDance\Events\Admin\Menu;
use SkautDance\Events\Admin\Migration_Error_Notice;
use SkautDance\Events\Admin\Order_Actions;
use SkautDance\Events\Admin\Orders_Screen;
use SkautDance\Events\Admin\Overview_Screen;
use SkautDance\Events\Admin\Payment_Actions;
use SkautDance\Events\Admin\Payments_Screen;
use SkautDance\Events\Admin\Privacy_Actions;
use SkautDance\Events\Admin\Privacy_Tools;
use SkautDance\Events\Admin\Settings_Screen;
use SkautDance\Events\Admin\Ticket_Type_Actions;
use SkautDance\Events\Admin\Ticket_Types_Section;
use SkautDance\Events\Application\Checkin\Checkin_Service;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Application\Frontend\Public_Hall_Map;
use SkautDance\Events\Application\Hall\Event_Hall_Service;
use SkautDance\Events\Application\Hall\Hall_Template_Service;
use SkautDance\Events\Application\Order\Checkout_Service;
use SkautDance\Events\Application\Order\Order_Service;
use SkautDance\Events\Application\Payment\Bank_Transfer_Provider;
use SkautDance\Events\Application\Payment\Payment_Matcher;
use SkautDance\Events\Application\Payment\Statement_Parser;
use SkautDance\Events\Application\Report\Event_Overview;
use SkautDance\Events\Application\Reservation\Reservation_Service;
use SkautDance\Events\Application\Ticket\Ticket_Type_Service;
use SkautDance\Events\Frontend\Hall_Map_Block;
use SkautDance\Events\Frontend\Order_Block;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\Rest\Checkin_Controller;
use SkautDance\Events\Infrastructure\Rest\Hall_Layout_Controller;
use SkautDance\Events\Infrastructure\Rest\Public_Hall_Controller;
use SkautDance\Events\Infrastructure\Rest\Rate_Limiter;
use SkautDance\Events\Infrastructure\Rest\Reservation_Controller;
use SkautDance\Events\Infrastructure\WordPress\Email_Sender;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;
use SkautDance\Events\Infrastructure\WordPress\Order_Expiry;
use SkautDance\Events\Infrastructure\WordPress\Order_Pdfs;
use SkautDance\Events\Infrastructure\WordPress\Reservation_Cleanup;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Schema_Site_Provisioner;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Plugin;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;
use SkautDance\Events\Tests\Unit\Hall\In_Memory_Event_Hall_Repository;
use SkautDance\Events\Tests\Unit\Hall\In_Memory_Hall_Template_Repository;
use SkautDance\Events\Tests\Unit\Order\In_Memory_Order_Repository;
use SkautDance\Events\Tests\Unit\Reservation\Fake_Reservation_Repository;
use SkautDance\Events\Tests\Unit\Ticket\In_Memory_Ticket_Type_Repository;

/**
 * Tests the wiring of the plugin without WordPress.
 *
 * @covers \SkautDance\Events\Plugin
 */
final class Plugin_Test extends TestCase {

	private const FILE = '/plugins/skaut-dance-events/skaut-dance-events.php';

	/**
	 * Tests that activation, deactivation, new-site provisioning and translations are hooked.
	 */
	public function test_register_wires_all_hooks(): void {
		$hooks        = new Fake_Hooks();
		$migrations   = new Migrations( array( new Fake_Migration( 1, array( 'events' ) ) ) );
		$migrator     = new Migrator( $migrations );
		$site_tables  = new Site_Tables( $migrations );
		$activator    = new Activator( new Schema_Site_Provisioner( $migrator ), 'skaut-dance-events/skaut-dance-events.php' );
		$deactivator  = new Deactivator();
		$roles        = new Role_Installer();
		$settings     = new Settings_Screen();
		$events       = new In_Memory_Event_Repository();
		$halls        = new In_Memory_Hall_Template_Repository();
		$event_halls  = new In_Memory_Event_Hall_Repository( $events );
		$tickets      = new In_Memory_Ticket_Type_Repository( $events );
		$bank         = ( new ReflectionClass( Wpdb_Payment_Repository::class ) )->newInstanceWithoutConstructor();
		$clock        = new Fixed_Clock( new \DateTimeImmutable() );
		$menu         = new Menu( new Overview_Screen( $events, new Event_Overview( $event_halls, $tickets, new Fake_Reservation_Repository(), $clock ), ( new ReflectionClass( Wpdb_Order_Query::class ) )->newInstanceWithoutConstructor(), ( new ReflectionClass( Wpdb_Checkin_Store::class ) )->newInstanceWithoutConstructor(), $clock ), new Events_Screen( $events, $event_halls, $halls, new Ticket_Types_Section( $tickets, $event_halls ) ), new Halls_Screen( $halls ), new Orders_Screen( ( new ReflectionClass( Wpdb_Order_Query::class ) )->newInstanceWithoutConstructor() ), new Payments_Screen( $bank ), new Checkin_Screen( $events, ( new ReflectionClass( Wpdb_Checkin_Store::class ) )->newInstanceWithoutConstructor(), $clock ), $settings );
		$notice       = new Migration_Error_Notice();
		$actions      = new Event_Actions( new Event_Service( $events, $clock ) );
		$hall_service = new Hall_Template_Service( $halls, $clock );
		$hall_actions = new Hall_Template_Actions( $hall_service );
		$event_hall   = new Event_Hall_Actions( new Event_Hall_Service( $events, $halls, $event_halls, $clock ) );
		$ticket_types = new Ticket_Type_Actions( new Ticket_Type_Service( $events, $tickets, $event_halls, $clock ) );
		$editor       = new Hall_Editor_Assets( self::FILE );
		$demo         = ( new ReflectionClass( Demo_Actions::class ) )->newInstanceWithoutConstructor();
		$admin        = new Admin_Hooks( $menu, $settings, $notice, $actions, $hall_actions, $event_hall, $ticket_types, $editor, new Payment_Actions( new Statement_Parser(), $bank, $clock, new Payment_Matcher( $bank, new In_Memory_Order_Repository(), $clock ) ), new Order_Actions( new Order_Service( new In_Memory_Order_Repository(), $clock ), ( new ReflectionClass( Wpdb_Email_Queue::class ) )->newInstanceWithoutConstructor(), $clock ), new Export_Actions( $events, ( new ReflectionClass( Wpdb_Order_Query::class ) )->newInstanceWithoutConstructor(), $bank, ( new ReflectionClass( Wpdb_Checkin_Store::class ) )->newInstanceWithoutConstructor(), $clock ), new Checkin_Actions( new Checkin_Service( ( new ReflectionClass( Wpdb_Checkin_Store::class ) )->newInstanceWithoutConstructor(), $clock ) ), ( new ReflectionClass( Privacy_Actions::class ) )->newInstanceWithoutConstructor(), ( new ReflectionClass( Privacy_Tools::class ) )->newInstanceWithoutConstructor(), $demo );
		$rest         = new Hall_Layout_Controller( $hall_service );
		$reservations = new Fake_Reservation_Repository();
		$public_map   = new Public_Hall_Map( $events, $event_halls, $tickets, $clock, $reservations );
		$frontend     = new Hall_Map_Block( self::FILE, $public_map, $events );
		$order_page   = new Order_Block( self::FILE, ( new ReflectionClass( Wpdb_Order_Query::class ) )->newInstanceWithoutConstructor(), new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Rate_Limiter(), $clock, new Order_Pdfs( ( new ReflectionClass( Wpdb_Order_Query::class ) )->newInstanceWithoutConstructor() ) );
		$public_rest  = new Public_Hall_Controller( $public_map );
		$reserve      = new Reservation_Service( $public_map, $reservations, $tickets, $clock );
		$orders       = new In_Memory_Order_Repository();
		$reserve_rest = new Reservation_Controller( $reserve, new Checkout_Service( $reserve, $public_map, $tickets, $orders, $clock, new Bank_Transfer_Provider( new WordPress_Payee_Settings() ) ), new Rate_Limiter() );
		$cleanup      = new Reservation_Cleanup( $reservations, $clock );
		$expiry       = new Order_Expiry( new Order_Service( $orders, $clock ) );
		$sender       = new Email_Sender( ( new ReflectionClass( Wpdb_Email_Queue::class ) )->newInstanceWithoutConstructor(), new Bank_Transfer_Provider( new WordPress_Payee_Settings() ), new Email_Templates(), $clock );
		$checkin      = new Checkin_Controller( new Checkin_Service( ( new ReflectionClass( Wpdb_Checkin_Store::class ) )->newInstanceWithoutConstructor(), $clock ), ( new ReflectionClass( Wpdb_Checkin_Store::class ) )->newInstanceWithoutConstructor(), new Rate_Limiter() );
		$plugin       = new Plugin( self::FILE, $hooks, $activator, $deactivator, $migrator, $site_tables, $roles, $admin, $rest, $frontend, $order_page, $public_rest, $reserve_rest, $cleanup, $expiry, $sender, $checkin );

		$plugin->register();

		$this->assertSame(
			array(
				array(
					'file'     => self::FILE,
					'callback' => array( $activator, 'activate' ),
				),
			),
			$hooks->activation
		);
		$this->assertSame(
			array(
				array(
					'file'     => self::FILE,
					'callback' => array( $deactivator, 'deactivate' ),
				),
			),
			$hooks->deactivation
		);
		$this->assertSame(
			array(
				array(
					'callback'      => array( $activator, 'provision_new_site' ),
					'priority'      => 200,
					'accepted_args' => 1,
				),
			),
			$hooks->actions['wp_initialize_site']
		);
		$this->assertSame(
			array(
				array(
					'callback'      => array( $plugin, 'load_textdomain' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
				array(
					'callback'      => array( $frontend, 'register_block' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
				array(
					'callback'      => array( $order_page, 'register_block' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
				array(
					'callback'      => array( $cleanup, 'schedule' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
				array(
					'callback'      => array( $expiry, 'schedule' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
				array(
					'callback'      => array( $sender, 'schedule' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
			),
			$hooks->actions['init']
		);
		$this->assertSame(
			array(
				array(
					'callback'      => array( $site_tables, 'add_to_dropped_tables' ),
					'priority'      => 10,
					'accepted_args' => 2,
				),
			),
			$hooks->actions['wpmu_drop_tables']
		);
		$this->assertSame(
			array(
				array(
					'callback'      => array( $migrator, 'migrate' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
				array(
					'callback'      => array( $roles, 'maybe_provision' ),
					'priority'      => 10,
					'accepted_args' => 1,
				),
			),
			$hooks->actions['plugins_loaded']
		);
		$this->assertSame( array( $menu, 'register' ), $hooks->actions['admin_menu'][0]['callback'] );
		$this->assertSame( array( $settings, 'register_settings' ), $hooks->actions['admin_init'][0]['callback'] );
		$this->assertSame( array( $settings, 'option_page_capability' ), $hooks->actions[ 'option_page_capability_' . Settings_Screen::OPTION_GROUP ][0]['callback'] );
		$this->assertSame( array( $notice, 'render' ), $hooks->actions['admin_notices'][0]['callback'] );
		foreach ( array(
			Event_Actions::SAVE   => 'handle_save',
			Event_Actions::STATUS => 'handle_status',
			Event_Actions::DELETE => 'handle_delete',
		) as $action => $method ) {
			$this->assertSame( array( $actions, $method ), $hooks->actions[ 'admin_post_' . $action ][0]['callback'] );
		}

		foreach ( array(
			Hall_Template_Actions::SAVE      => 'handle_save',
			Hall_Template_Actions::DUPLICATE => 'handle_duplicate',
			Hall_Template_Actions::DELETE    => 'handle_delete',
			Hall_Template_Actions::IMPORT    => 'handle_import',
			Hall_Template_Actions::EXPORT    => 'handle_export',
		) as $action => $method ) {
			$this->assertSame( array( $hall_actions, $method ), $hooks->actions[ 'admin_post_' . $action ][0]['callback'] );
		}

		$this->assertSame( array( $editor, 'enqueue' ), $hooks->actions['admin_enqueue_scripts'][0]['callback'] );
		$this->assertSame( array( $rest, 'register_routes' ), $hooks->actions['rest_api_init'][0]['callback'] );
		$this->assertSame( array( $public_rest, 'register_routes' ), $hooks->actions['rest_api_init'][1]['callback'] );
		$this->assertSame( array( $reserve_rest, 'register_routes' ), $hooks->actions['rest_api_init'][2]['callback'] );
		$this->assertSame( array( $checkin, 'register_routes' ), $hooks->actions['rest_api_init'][3]['callback'] );
		$this->assertSame( array( $cleanup, 'add_schedule' ), $hooks->actions['cron_schedules'][0]['callback'] );
		$this->assertSame( array( $cleanup, 'run' ), $hooks->actions[ Reservation_Cleanup::HOOK ][0]['callback'] );
		$this->assertSame( array( $expiry, 'run' ), $hooks->actions[ Order_Expiry::HOOK ][0]['callback'] );
		$this->assertSame( array( $sender, 'run' ), $hooks->actions[ Email_Sender::HOOK ][0]['callback'] );
		$this->assertSame( array( $sender, 'flush' ), $hooks->actions['shutdown'][0]['callback'] );
		$this->assertSame( array( $frontend, 'editor_data' ), $hooks->actions['enqueue_block_editor_assets'][0]['callback'] );

		$this->assertSame( array( $event_hall, 'handle_assign' ), $hooks->actions[ 'admin_post_' . Event_Hall_Actions::ASSIGN ][0]['callback'] );
		$this->assertSame( array( $event_hall, 'handle_remove' ), $hooks->actions[ 'admin_post_' . Event_Hall_Actions::REMOVE ][0]['callback'] );
		$this->assertSame( array( $ticket_types, 'handle_save' ), $hooks->actions[ 'admin_post_' . Ticket_Type_Actions::SAVE ][0]['callback'] );
		$this->assertSame( array( $ticket_types, 'handle_delete' ), $hooks->actions[ 'admin_post_' . Ticket_Type_Actions::DELETE ][0]['callback'] );
		$this->assertSame( array( $ticket_types, 'handle_assign' ), $hooks->actions[ 'admin_post_' . Ticket_Type_Actions::ASSIGN ][0]['callback'] );
		$this->assertSame( array( $demo, 'handle' ), $hooks->actions[ 'admin_post_' . Demo_Actions::ACTION ][0]['callback'] );

		$this->assertSame( array( $order_page, 'protect' ), $hooks->actions['template_redirect'][0]['callback'] );
		$this->assertCount( 42, $hooks->actions, 'No other hooks are registered.' );
	}
}

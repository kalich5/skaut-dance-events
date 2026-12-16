<?php
/**
 * Plugin Name:       Skaut Dance Events
 * Plugin URI:        https://github.com/kalich5/skaut-dance-events
 * Description:       Event, seating, ticketing and bank-transfer payment management for scout dance events.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       skaut-dance-events
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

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
use SkautDance\Events\Cli\Demo_Command;
use SkautDance\Events\Frontend\Hall_Map_Block;
use SkautDance\Events\Frontend\Order_Block;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\Database\Wpdb_Transaction;
use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Checkin_Store;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Email_Queue;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Hall_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Event_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Hall_Template_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Anonymizer;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Query;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Order_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Payment_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Reservation_Repository;
use SkautDance\Events\Infrastructure\Persistence\Wpdb_Ticket_Type_Repository;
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
use SkautDance\Events\Infrastructure\WordPress\WordPress_Clock;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Hooks;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Schema_Site_Provisioner;
use SkautDance\Events\Lifecycle\Site_Provisioners;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SKAUT_DANCE_EVENTS_FILE', __FILE__ );

require_once __DIR__ . '/autoload.php';

( static function (): void {
	$migrations   = Migrations::shipped();
	$migrator     = new Migrator( $migrations );
	$roles        = new Role_Installer();
	$settings     = new Settings_Screen();
	$events       = new Wpdb_Event_Repository( $GLOBALS['wpdb'] );
	$halls        = new Wpdb_Hall_Template_Repository( $GLOBALS['wpdb'] );
	$clock        = new WordPress_Clock();
	$hall_service = new Hall_Template_Service( $halls, $clock );
	$event_halls  = new Wpdb_Event_Hall_Repository( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ) );
	$tickets      = new Wpdb_Ticket_Type_Repository( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ) );
	$reservations = new Wpdb_Reservation_Repository( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ) );
	$public_map   = new Public_Hall_Map( $events, $event_halls, $tickets, $clock, $reservations );
	$reserve      = new Reservation_Service( $public_map, $reservations, $tickets, $clock );
	$emails       = new Wpdb_Email_Queue( $GLOBALS['wpdb'] );
	$orders       = new Wpdb_Order_Repository( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ), $emails );
	$payments     = new Bank_Transfer_Provider( new WordPress_Payee_Settings() );
	$checkout     = new Checkout_Service( $reserve, $public_map, $tickets, $orders, $clock, $payments );
	$bank         = new Wpdb_Payment_Repository( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ) );
	$door         = new Wpdb_Checkin_Store( $GLOBALS['wpdb'] );
	$anonymizer   = new Wpdb_Order_Anonymizer( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ) );

	( new Plugin(
		__FILE__,
		new WordPress_Hooks(),
		new Activator( new Site_Provisioners( new Schema_Site_Provisioner( $migrator ), $roles ), plugin_basename( __FILE__ ) ),
		new Deactivator(),
		$migrator,
		new Site_Tables( $migrations ),
		$roles,
		new Admin_Hooks(
			new Menu( new Overview_Screen( $events, new Event_Overview( $event_halls, $tickets, $reservations, $clock ), new Wpdb_Order_Query( $GLOBALS['wpdb'] ), $door, $clock ), new Events_Screen( $events, $event_halls, $halls, new Ticket_Types_Section( $tickets, $event_halls ) ), new Halls_Screen( $halls ), new Orders_Screen( new Wpdb_Order_Query( $GLOBALS['wpdb'] ) ), new Payments_Screen( $bank ), new Checkin_Screen( $events, $door, $clock ), $settings ),
			$settings,
			new Migration_Error_Notice(),
			new Event_Actions( new Event_Service( $events, $clock ) ),
			new Hall_Template_Actions( $hall_service ),
			new Event_Hall_Actions( new Event_Hall_Service( $events, $halls, $event_halls, $clock ) ),
			new Ticket_Type_Actions( new Ticket_Type_Service( $events, $tickets, $event_halls, $clock ) ),
			new Hall_Editor_Assets( __FILE__ ),
			new Payment_Actions( new Statement_Parser(), $bank, $clock, new Payment_Matcher( $bank, $orders, $clock ) ),
			new Order_Actions( new Order_Service( $orders, $clock ), $emails, $clock ),
			new Export_Actions( $events, new Wpdb_Order_Query( $GLOBALS['wpdb'] ), $bank, $door, $clock ),
			new Checkin_Actions( new Checkin_Service( $door, $clock ) ),
			new Privacy_Actions( $anonymizer, new Wpdb_Order_Query( $GLOBALS['wpdb'] ), $events, $clock ),
			new Privacy_Tools( $anonymizer, $clock ),
			new Demo_Actions( new Demo_Data( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ), $clock ) )
		),
		new Hall_Layout_Controller( $hall_service ),
		new Hall_Map_Block( __FILE__, $public_map, $events ),
		new Order_Block( __FILE__, new Wpdb_Order_Query( $GLOBALS['wpdb'] ), $payments, new Rate_Limiter(), $clock, new Order_Pdfs( new Wpdb_Order_Query( $GLOBALS['wpdb'] ) ) ),
		new Public_Hall_Controller( $public_map ),
		new Reservation_Controller( $reserve, $checkout, new Rate_Limiter() ),
		new Reservation_Cleanup( $reservations, $clock ),
		new Order_Expiry( new Order_Service( $orders, $clock ) ),
		new Email_Sender( $emails, $payments, new Email_Templates(), $clock, new Order_Pdfs( new Wpdb_Order_Query( $GLOBALS['wpdb'] ) ) ),
		new Checkin_Controller( new Checkin_Service( $door, $clock ), $door, new Rate_Limiter() )
	) )->register();

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::add_command( 'skaut-dance-events demo', new Demo_Command( new Demo_Data( $GLOBALS['wpdb'], new Wpdb_Transaction( $GLOBALS['wpdb'] ), $clock ) ) );
	}
} )();

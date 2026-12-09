<?php
/**
 * Contains the Plugin_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Admin\Admin_Hooks;
use SkautDance\Events\Admin\Event_Actions;
use SkautDance\Events\Admin\Events_Screen;
use SkautDance\Events\Admin\Menu;
use SkautDance\Events\Admin\Migration_Error_Notice;
use SkautDance\Events\Admin\Settings_Screen;
use SkautDance\Events\Application\Event\Event_Service;
use SkautDance\Events\Infrastructure\Database\Migrations;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Schema_Site_Provisioner;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Plugin;
use SkautDance\Events\Tests\Unit\Event\Fixed_Clock;
use SkautDance\Events\Tests\Unit\Event\In_Memory_Event_Repository;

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
		$hooks       = new Fake_Hooks();
		$migrations  = new Migrations( array( new Fake_Migration( 1, array( 'events' ) ) ) );
		$migrator    = new Migrator( $migrations );
		$site_tables = new Site_Tables( $migrations );
		$activator   = new Activator( new Schema_Site_Provisioner( $migrator ), 'skaut-dance-events/skaut-dance-events.php' );
		$deactivator = new Deactivator();
		$roles       = new Role_Installer();
		$settings    = new Settings_Screen();
		$events      = new In_Memory_Event_Repository();
		$menu        = new Menu( new Events_Screen( $events ), $settings );
		$notice      = new Migration_Error_Notice();
		$actions     = new Event_Actions( new Event_Service( $events, new Fixed_Clock( new \DateTimeImmutable() ) ) );
		$admin       = new Admin_Hooks( $menu, $settings, $notice, $actions );
		$plugin      = new Plugin( self::FILE, $hooks, $activator, $deactivator, $migrator, $site_tables, $roles, $admin );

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

		$this->assertCount( 11, $hooks->actions, 'No other hooks are registered.' );
	}
}

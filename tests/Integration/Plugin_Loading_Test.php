<?php
/**
 * Contains the Plugin_Loading_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Admin\Menu;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Site_Tables;
use SkautDance\Events\Plugin;
use WP_UnitTestCase;

/**
 * Tests that the plugin loads in WordPress and its lifecycle runs on a single site.
 *
 * @covers \SkautDance\Events\Plugin
 * @covers \SkautDance\Events\Lifecycle\Activator
 * @covers \SkautDance\Events\Lifecycle\Deactivator
 * @covers \SkautDance\Events\Infrastructure\WordPress\WordPress_Hooks
 */
final class Plugin_Loading_Test extends WP_UnitTestCase {

	/**
	 * Tests that the loaded plugin hooked new-site provisioning.
	 */
	public function test_new_site_provisioning_is_hooked(): void {
		$callback = $this->find_callback( 'wp_initialize_site', 200 );

		$this->assertInstanceOf( Activator::class, $callback[0] );
		$this->assertSame( 'provision_new_site', $callback[1] );
	}

	/**
	 * Tests that the loaded plugin hooked loading of its translations, and the loader runs.
	 */
	public function test_textdomain_loading_is_hooked(): void {
		$callback = $this->find_callback( 'init', 10 );

		$this->assertInstanceOf( Plugin::class, $callback[0] );
		$this->assertSame( 'load_textdomain', $callback[1] );

		$callback[0]->load_textdomain();
	}

	/**
	 * Tests that the loaded plugin hooked the lazy schema and roles checks, the table drop on site deletion and the admin menu.
	 */
	public function test_schema_hooks_are_registered(): void {
		$lazy_check = $this->find_callback( 'plugins_loaded', 10, Migrator::class );
		$lazy_roles = $this->find_callback( 'plugins_loaded', 10, Role_Installer::class );
		$site_drop  = $this->find_callback( 'wpmu_drop_tables', 10 );
		$menu       = $this->find_callback( 'admin_menu', 10 );

		$this->assertInstanceOf( Migrator::class, $lazy_check[0] );
		$this->assertSame( 'migrate', $lazy_check[1] );
		$this->assertInstanceOf( Site_Tables::class, $site_drop[0] );
		$this->assertSame( 'add_to_dropped_tables', $site_drop[1] );
		$this->assertSame( 'maybe_provision', $lazy_roles[1] );
		$this->assertInstanceOf( Menu::class, $menu[0] );
	}

	/**
	 * Tests that activation provisions the current site and deactivation runs.
	 */
	public function test_activation_and_deactivation(): void {
		$provisioner = new Recording_Site_Provisioner();

		( new Activator( $provisioner, 'skaut-dance-events/skaut-dance-events.php' ) )->activate( false );
		( new Deactivator() )->deactivate();

		$this->assertSame( array( get_current_blog_id() ), $provisioner->site_ids );
	}

	/**
	 * Finds the callback of this plugin registered for a hook.
	 *
	 * @param string $hook     The hook name.
	 * @param int    $priority The priority.
	 * @param string $class    The class of the callback object, or any plugin class.
	 *
	 * @return array{0: object, 1: string}
	 */
	private function find_callback( string $hook, int $priority, string $class = 'SkautDance\\Events\\' ): array {
		global $wp_filter;

		foreach ( $wp_filter[ $hook ]->callbacks[ $priority ] ?? array() as $registered ) {
			$function = $registered['function'];

			if ( is_array( $function ) && is_object( $function[0] ) && str_starts_with( $function[0]::class, $class ) ) {
				return array( $function[0], (string) $function[1] );
			}
		}

		$this->fail( "No callback of the plugin on $hook at priority $priority." );
	}
}

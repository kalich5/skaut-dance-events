<?php
/**
 * Contains the Plugin_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SkautDance\Events\Lifecycle\Activator;
use SkautDance\Events\Lifecycle\Deactivator;
use SkautDance\Events\Lifecycle\Noop_Site_Provisioner;
use SkautDance\Events\Plugin;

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
		$activator   = new Activator( new Noop_Site_Provisioner(), 'skaut-dance-events/skaut-dance-events.php' );
		$deactivator = new Deactivator();
		$plugin      = new Plugin( self::FILE, $hooks, $activator, $deactivator );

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
		$this->assertCount( 2, $hooks->actions, 'No other actions are registered.' );
	}
}

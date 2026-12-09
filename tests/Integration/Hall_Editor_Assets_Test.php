<?php
/**
 * Contains the Hall_Editor_Assets_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Admin\Hall_Editor_Assets;
use SkautDance\Events\Admin\Halls_Screen;
use SkautDance\Events\Lifecycle\Role_Installer;
use WP_UnitTestCase;

/**
 * Tests that the editor loads only on the Edit Hall screen and only with a build.
 *
 * @covers \SkautDance\Events\Admin\Hall_Editor_Assets
 */
final class Hall_Editor_Assets_Test extends WP_UnitTestCase {

	private const HOOK = 'skaut-dance-events_page_' . Halls_Screen::SLUG;

	/**
	 * A plugin directory with a fake build.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Creates a fake build and a hall manager.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->dir = get_temp_dir() . 'sde-assets-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir . '/build' );
		file_put_contents( $this->dir . '/build/hall-editor.asset.php', "<?php return array( 'dependencies' => array( 'wp-element', 'wp-components' ), 'version' => 'abc' );" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $this->dir . '/build/hall-editor.css', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		( new Role_Installer() )->provision();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );
		$_GET['action'] = 'edit';
	}

	/**
	 * Removes the fake build and the queued assets.
	 */
	public function tear_down(): void {
		unset( $_GET['action'] );
		wp_dequeue_script( Hall_Editor_Assets::HANDLE );
		wp_deregister_script( Hall_Editor_Assets::HANDLE );
		wp_dequeue_style( Hall_Editor_Assets::HANDLE );
		wp_deregister_style( Hall_Editor_Assets::HANDLE );

		foreach ( array( 'hall-editor.asset.php', 'hall-editor.css' ) as $file ) {
			wp_delete_file( $this->dir . '/build/' . $file );
		}
		rmdir( $this->dir . '/build' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

		parent::tear_down();
	}

	/**
	 * Tests that the editor script and style load with the build's dependencies.
	 */
	public function test_enqueues_on_edit_screen(): void {
		$this->assets()->enqueue( self::HOOK );

		$this->assertTrue( wp_script_is( Hall_Editor_Assets::HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Hall_Editor_Assets::HANDLE, 'enqueued' ) );
		$script = wp_scripts()->registered[ Hall_Editor_Assets::HANDLE ];
		$this->assertSame( array( 'wp-element', 'wp-components' ), array_slice( $script->deps, 0, 2 ), 'The build dependencies; translations add wp-i18n.' );
		$this->assertSame( 'abc', $script->ver );
	}

	/**
	 * Tests the cases that keep the static preview.
	 */
	public function test_skips_elsewhere(): void {
		$this->assets()->enqueue( 'toplevel_page_skaut-dance-events' );
		$this->assertFalse( wp_script_is( Hall_Editor_Assets::HANDLE, 'enqueued' ), 'Another screen.' );

		$_GET['action'] = 'new';
		$this->assets()->enqueue( self::HOOK );
		$this->assertFalse( wp_script_is( Hall_Editor_Assets::HANDLE, 'enqueued' ), 'Not the edit view.' );

		$_GET['action'] = 'edit';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_payment_manager' ) ) );
		$this->assets()->enqueue( self::HOOK );
		$this->assertFalse( wp_script_is( Hall_Editor_Assets::HANDLE, 'enqueued' ), 'No capability.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );
		( new Hall_Editor_Assets( $this->dir . '/missing/skaut-dance-events.php' ) )->enqueue( self::HOOK );
		$this->assertFalse( wp_script_is( Hall_Editor_Assets::HANDLE, 'enqueued' ), 'No build.' );
	}

	/**
	 * The loader for the fake plugin directory.
	 */
	private function assets(): Hall_Editor_Assets {
		return new Hall_Editor_Assets( $this->dir . '/skaut-dance-events.php' );
	}
}

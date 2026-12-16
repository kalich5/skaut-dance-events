<?php
/**
 * Contains the Admin_Screens_Test class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Tests\Integration;

use SkautDance\Events\Admin\Menu;
use SkautDance\Events\Admin\Migration_Error_Notice;
use SkautDance\Events\Admin\Settings_Screen;
use SkautDance\Events\Infrastructure\Database\Migrator;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Role_Installer;
use SkautDance\Events\Lifecycle\Uninstaller;
use WP_UnitTestCase;
use WPDieException;

/**
 * Tests the admin menu, the settings screen and the migration error notice.
 *
 * @covers \SkautDance\Events\Admin\Menu
 * @covers \SkautDance\Events\Admin\Settings_Screen
 * @covers \SkautDance\Events\Admin\Migration_Error_Notice
 */
final class Admin_Screens_Test extends WP_UnitTestCase {

	/**
	 * Loads the admin API, which WordPress loads only on admin requests, and installs the plugin roles.
	 */
	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';

		( new Role_Installer() )->provision();
	}

	/**
	 * Removes the plugin roles and resets the admin menu globals.
	 */
	public function tear_down(): void {
		$GLOBALS['menu']    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test reset.
		$GLOBALS['submenu'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test reset.
		( new Role_Installer() )->uninstall();

		parent::tear_down();
	}

	/**
	 * Tests which users get the settings screen in the menu.
	 *
	 * @dataProvider menu_access
	 *
	 * @param string $role     The user's role.
	 * @param bool   $expected Whether the settings screen is in the menu.
	 */
	public function test_menu_per_role( string $role, bool $expected ): void {
		global $submenu;

		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$settings = new Settings_Screen();

		( new Menu( $settings ) )->register();

		$slugs = array_column( $submenu[ $settings->slug() ] ?? array(), 2 );
		$this->assertSame( $expected, in_array( $settings->slug(), $slugs, true ) );
	}

	/**
	 * Roles and whether they see the settings screen.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function menu_access(): array {
		return array(
			'administrator'    => array( 'administrator', true ),
			'event manager'    => array( 'sd_event_manager', false ),
			'payment manager'  => array( 'sd_payment_manager', false ),
			'check-in manager' => array( 'sd_checkin_manager', false ),
			'viewer'           => array( 'sd_viewer', false ),
			'editor'           => array( 'editor', false ),
		);
	}

	/**
	 * Tests that the settings screen refuses users without the capability.
	 */
	public function test_settings_render_refuses_without_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );

		$this->expectException( WPDieException::class );

		( new Settings_Screen() )->render();
	}

	/**
	 * Tests the settings screen for an administrator, saving and sanitization.
	 */
	public function test_settings_save(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$settings = new Settings_Screen();
		$settings->register_settings();

		ob_start();
		$settings->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="' . Uninstaller::DELETE_DATA_OPTION . '"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertSame( 'sd_manage_settings', $settings->option_page_capability() );

		update_option( Uninstaller::DELETE_DATA_OPTION, '1' );
		$this->assertTrue( (bool) get_option( Uninstaller::DELETE_DATA_OPTION ) );
		update_option( Uninstaller::DELETE_DATA_OPTION, 'malicious<script>' );
		$this->assertFalse( (bool) get_option( Uninstaller::DELETE_DATA_OPTION ), 'Only a checked checkbox enables deletion.' );
		update_option( Uninstaller::DELETE_DATA_OPTION, '' );
		$this->assertFalse( (bool) get_option( Uninstaller::DELETE_DATA_OPTION ) );

		// The bank account is normalized; an invalid one keeps the saved value and reports an error.
		$this->assertStringContainsString( 'name="' . WordPress_Payee_Settings::ACCOUNT_OPTION . '"', $html );
		update_option( WordPress_Payee_Settings::ACCOUNT_OPTION, ' 000019-2000145399 / 0800 ' );
		$this->assertSame( '19-2000145399/0800', get_option( WordPress_Payee_Settings::ACCOUNT_OPTION ) );
		update_option( WordPress_Payee_Settings::ACCOUNT_OPTION, '19-2000145398/0800' );
		$this->assertSame( array( '19-2000145399/0800', 'invalid_account' ), array( get_option( WordPress_Payee_Settings::ACCOUNT_OPTION ), get_settings_errors( WordPress_Payee_Settings::ACCOUNT_OPTION )[0]['code'] ?? null ) );
		update_option( WordPress_Payee_Settings::HOLDER_OPTION, '<b>Skaut</b> Praha' );
		$this->assertSame( 'Skaut Praha', get_option( WordPress_Payee_Settings::HOLDER_OPTION ) );

		ob_start();
		$settings->render_account_field();
		$this->assertStringContainsString( 'IBAN: CZ6508000000192000145399', (string) ob_get_clean() );
	}

	/**
	 * Tests the migration error notice is shown only to settings managers and only on an error.
	 */
	public function test_migration_error_notice(): void {
		$notice = new Migration_Error_Notice();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( '', $this->render( $notice ) );

		update_option( Migrator::ERROR_OPTION, array( 'version' => 3 ) );
		$this->assertStringContainsString( 'version 3', $this->render( $notice ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'sd_event_manager' ) ) );
		$this->assertSame( '', $this->render( $notice ) );
	}

	/**
	 * Renders a notice.
	 *
	 * @param Migration_Error_Notice $notice The notice.
	 */
	private function render( Migration_Error_Notice $notice ): string {
		ob_start();
		$notice->render();

		return (string) ob_get_clean();
	}
}

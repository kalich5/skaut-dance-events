<?php
/**
 * Contains the Settings_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Lifecycle\Uninstaller;

/**
 * The per-site plugin settings, saved through the WordPress Settings API (nonce and capability included).
 */
final class Settings_Screen implements Screen {

	public const OPTION_GROUP = 'skaut_dance_events_settings';

	private const SECTION = 'skaut_dance_events_data';

	/**
	 * The page slug.
	 *
	 * @return non-falsy-string
	 */
	public function slug(): string {
		return 'skaut-dance-events-settings';
	}

	/**
	 * The translated title.
	 */
	public function title(): string {
		return __( 'Settings', 'skaut-dance-events' );
	}

	/**
	 * The capability required to open the screen and save its options.
	 */
	public function capability(): Capability {
		return Capability::Manage_Settings;
	}

	/**
	 * The capability `options.php` requires to save this option group (`option_page_capability_*`).
	 */
	public function option_page_capability(): string {
		return $this->capability()->value;
	}

	/**
	 * Registers the settings, section and fields (`admin_init`).
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			Uninstaller::DELETE_DATA_OPTION,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( $this, 'sanitize_flag' ),
			)
		);
		add_settings_section(
			self::SECTION,
			__( 'Data', 'skaut-dance-events' ),
			static function (): void {},
			$this->slug()
		);
		add_settings_field(
			Uninstaller::DELETE_DATA_OPTION,
			__( 'Delete data on uninstall', 'skaut-dance-events' ),
			array( $this, 'render_delete_data_field' ),
			$this->slug(),
			self::SECTION,
			array( 'label_for' => Uninstaller::DELETE_DATA_OPTION )
		);
	}

	/**
	 * Sanitizes a checkbox value to a boolean.
	 *
	 * @param mixed $value The submitted value.
	 */
	public function sanitize_flag( mixed $value ): bool {
		// Only the checkbox value enables deletion; anything else is off.
		return true === $value || '1' === $value;
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		echo '<div class="wrap"><h1>' . esc_html( $this->title() ) . '</h1><form method="post" action="options.php">';
		settings_fields( self::OPTION_GROUP );
		do_settings_sections( $this->slug() );
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Renders the checkbox for deleting data on uninstall, with a warning.
	 */
	public function render_delete_data_field(): void {
		printf(
			'<input type="checkbox" id="%1$s" name="%1$s" value="1" aria-describedby="%1$s-description" %2$s> <p class="description" id="%1$s-description">%3$s</p>',
			esc_attr( Uninstaller::DELETE_DATA_OPTION ),
			checked( (bool) get_option( Uninstaller::DELETE_DATA_OPTION, false ), true, false ),
			esc_html__( 'When the plugin is deleted, irreversibly delete all its tables on this site, including orders, payments and other financial records. Leave unchecked to keep the data.', 'skaut-dance-events' )
		);
	}
}

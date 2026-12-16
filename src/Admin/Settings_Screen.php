<?php
/**
 * Contains the Settings_Screen class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Capability;
use SkautDance\Events\Domain\Payment\Bank_Account;
use SkautDance\Events\Domain\Payment\Invalid_Bank_Account;
use SkautDance\Events\Infrastructure\Demo\Demo_Data;
use SkautDance\Events\Infrastructure\WordPress\Order_Link;
use SkautDance\Events\Infrastructure\WordPress\WordPress_Payee_Settings;
use SkautDance\Events\Lifecycle\Uninstaller;

/**
 * The per-site plugin settings, saved through the WordPress Settings API (nonce and capability included).
 */
final class Settings_Screen implements Screen {

	public const OPTION_GROUP = 'skaut_dance_events_settings';

	private const SECTION = 'skaut_dance_events_data';

	private const PAYMENT_SECTION = 'skaut_dance_events_payment';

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
		register_setting(
			self::OPTION_GROUP,
			WordPress_Payee_Settings::ACCOUNT_OPTION,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_account' ),
			)
		);
		register_setting(
			self::OPTION_GROUP,
			WordPress_Payee_Settings::HOLDER_OPTION,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_holder' ),
			)
		);
		register_setting(
			self::OPTION_GROUP,
			Order_Link::PAGE_OPTION,
			array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			)
		);
		add_settings_section(
			self::PAYMENT_SECTION,
			__( 'Payments', 'skaut-dance-events' ),
			static function (): void {},
			$this->slug()
		);
		add_settings_field(
			WordPress_Payee_Settings::ACCOUNT_OPTION,
			__( 'Bank account', 'skaut-dance-events' ),
			array( $this, 'render_account_field' ),
			$this->slug(),
			self::PAYMENT_SECTION,
			array( 'label_for' => WordPress_Payee_Settings::ACCOUNT_OPTION )
		);
		add_settings_field(
			WordPress_Payee_Settings::HOLDER_OPTION,
			__( 'Account holder', 'skaut-dance-events' ),
			array( $this, 'render_holder_field' ),
			$this->slug(),
			self::PAYMENT_SECTION,
			array( 'label_for' => WordPress_Payee_Settings::HOLDER_OPTION )
		);
		add_settings_field(
			Order_Link::PAGE_OPTION,
			__( 'Order page', 'skaut-dance-events' ),
			array( $this, 'render_order_page_field' ),
			$this->slug(),
			self::PAYMENT_SECTION,
			array( 'label_for' => Order_Link::PAGE_OPTION )
		);
		( new Email_Settings_Section() )->register( self::OPTION_GROUP, $this->slug() );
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
	 * Renders the order page select.
	 */
	public function render_order_page_field(): void {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its output.
		wp_dropdown_pages(
			array(
				'name'              => Order_Link::PAGE_OPTION,
				'id'                => Order_Link::PAGE_OPTION,
				'selected'          => absint( get_option( Order_Link::PAGE_OPTION, 0 ) ),
				'show_option_none'  => esc_html__( '— None —', 'skaut-dance-events' ),
				'option_none_value' => '0',
			)
		);
		// phpcs:enable
		printf( '<p class="description">%s</p>', esc_html__( 'A page with the Order block. Emails link to it so customers can see their order.', 'skaut-dance-events' ) );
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
	 * Normalizes a Czech bank account; an invalid one keeps the saved value and shows an error.
	 *
	 * @param mixed $value The submitted value.
	 */
	public function sanitize_account( mixed $value ): string {
		$text = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';

		if ( '' === $text ) {
			return '';
		}

		try {
			return (string) Bank_Account::parse( $text );
		} catch ( Invalid_Bank_Account ) {
			add_settings_error( WordPress_Payee_Settings::ACCOUNT_OPTION, 'invalid_account', __( 'The bank account number is not valid. Use the format prefix-number/bank, e.g. 19-2000145399/0800.', 'skaut-dance-events' ) );
			$saved = get_option( WordPress_Payee_Settings::ACCOUNT_OPTION, '' );

			return is_string( $saved ) ? $saved : '';
		}
	}

	/**
	 * Sanitizes the account holder name.
	 *
	 * @param mixed $value The submitted value.
	 */
	public function sanitize_holder( mixed $value ): string {
		return is_string( $value ) ? mb_substr( trim( sanitize_text_field( $value ) ), 0, 70 ) : '';
	}

	/**
	 * Renders the bank account field with the derived IBAN.
	 */
	public function render_account_field(): void {
		$account = ( new WordPress_Payee_Settings() )->account();

		printf(
			'<input type="text" class="regular-text" id="%1$s" name="%1$s" value="%2$s" aria-describedby="%1$s-description" autocomplete="off"> <p class="description" id="%1$s-description">%3$s</p>',
			esc_attr( WordPress_Payee_Settings::ACCOUNT_OPTION ),
			esc_attr( null === $account ? '' : (string) $account ),
			esc_html(
				null === $account
					? __( 'Czech account number for bank transfers and QR payments, e.g. 19-2000145399/0800. Leave empty to show no payment details.', 'skaut-dance-events' )
					/* translators: %s: IBAN */
					: sprintf( __( 'IBAN: %s', 'skaut-dance-events' ), $account->iban() )
			)
		);
	}

	/**
	 * Renders the account holder field.
	 */
	public function render_holder_field(): void {
		$holder = get_option( WordPress_Payee_Settings::HOLDER_OPTION, '' );

		printf(
			'<input type="text" class="regular-text" id="%1$s" name="%1$s" value="%2$s" maxlength="70">',
			esc_attr( WordPress_Payee_Settings::HOLDER_OPTION ),
			esc_attr( is_string( $holder ) ? $holder : '' )
		);
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability()->value ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'skaut-dance-events' ), 403 );
		}

		echo '<div class="wrap"><h1>' . esc_html( $this->title() ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message to show.
		$notice = Demo_Actions::notice( isset( $_GET[ Demo_Actions::RESULT ] ) && is_string( $_GET[ Demo_Actions::RESULT ] ) ? sanitize_key( $_GET[ Demo_Actions::RESULT ] ) : '' );

		if ( null !== $notice ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}

		echo '<form method="post" action="options.php">';
		settings_fields( self::OPTION_GROUP );
		do_settings_sections( $this->slug() );
		submit_button();
		echo '</form>';
		Demo_Actions::form( is_array( get_option( Demo_Data::OPTION ) ) );
		echo '</div>';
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

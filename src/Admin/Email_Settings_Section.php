<?php
/**
 * Contains the Email_Settings_Section class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Admin;

use SkautDance\Events\Application\Email\Email_Type;
use SkautDance\Events\Infrastructure\WordPress\Email_Templates;

/**
 * The email settings on the Settings screen: sender and per-email subject and body (ADR-0027).
 */
final class Email_Settings_Section {

	private const SECTION = 'skaut_dance_events_emails';

	/**
	 * Registers the settings and fields.
	 *
	 * @param string $group The option group.
	 * @param string $page  The settings page slug.
	 */
	public function register( string $group, string $page ): void {
		add_settings_section(
			self::SECTION,
			__( 'Emails', 'skaut-dance-events' ),
			array( $this, 'render_intro' ),
			$page
		);

		$this->text_setting( $group, $page, Email_Templates::SENDER_NAME_OPTION, __( 'Sender name', 'skaut-dance-events' ), 'text', get_bloginfo( 'name' ) );
		$this->text_setting( $group, $page, Email_Templates::SENDER_EMAIL_OPTION, __( 'Sender email', 'skaut-dance-events' ), 'email', (string) get_option( 'admin_email' ) );

		foreach ( Email_Type::cases() as $type ) {
			$this->text_setting( $group, $page, Email_Templates::option( $type, 'subject' ), self::label( $type ) . ' – ' . __( 'subject', 'skaut-dance-events' ), 'text', Email_Templates::defaults( $type )[0] );
			register_setting(
				$group,
				Email_Templates::option( $type, 'body' ),
				array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => static fn( mixed $value ): string => is_string( $value ) ? wp_kses_post( $value ) : '',
				)
			);
			add_settings_field(
				Email_Templates::option( $type, 'body' ),
				self::label( $type ) . ' – ' . __( 'text', 'skaut-dance-events' ),
				array( $this, 'render_body' ),
				$page,
				self::SECTION,
				array(
					'label_for' => Email_Templates::option( $type, 'body' ),
					'type'      => $type,
				)
			);
		}
	}

	/**
	 * Explains the placeholders.
	 */
	public function render_intro(): void {
		echo '<p>' . esc_html__( 'Leave a field empty to use the default text. Placeholders:', 'skaut-dance-events' ) . ' <code>' . esc_html( implode( ' ', Email_Templates::PLACEHOLDERS ) ) . '</code></p>';
	}

	/**
	 * Renders a one-line text field.
	 *
	 * @param array{label_for: string, input: string, placeholder: string} $args The field.
	 */
	public function render_text( array $args ): void {
		$value = get_option( $args['label_for'], '' );

		printf(
			'<input type="%3$s" class="regular-text" id="%1$s" name="%1$s" value="%2$s" placeholder="%4$s">',
			esc_attr( $args['label_for'] ),
			esc_attr( is_string( $value ) ? $value : '' ),
			esc_attr( $args['input'] ),
			esc_attr( $args['placeholder'] )
		);
	}

	/**
	 * Renders a body textarea with the default text as placeholder.
	 *
	 * @param array{label_for: string, type: Email_Type} $args The field.
	 */
	public function render_body( array $args ): void {
		$value = get_option( $args['label_for'], '' );

		printf(
			'<textarea class="large-text" rows="8" id="%1$s" name="%1$s" placeholder="%3$s">%2$s</textarea>',
			esc_attr( $args['label_for'] ),
			esc_textarea( is_string( $value ) ? $value : '' ),
			esc_attr( Email_Templates::defaults( $args['type'] )[1] )
		);
	}

	/**
	 * Registers a sanitized one-line setting and its field.
	 *
	 * @param string $group       The option group.
	 * @param string $page        The page.
	 * @param string $option      The option.
	 * @param string $label       The label.
	 * @param string $input       `text` or `email`.
	 * @param string $placeholder The default shown as placeholder.
	 */
	private function text_setting( string $group, string $page, string $option, string $label, string $input, string $placeholder ): void {
		register_setting(
			$group,
			$option,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'email' === $input ? array( self::class, 'sanitize_email' ) : array( self::class, 'sanitize_text' ),
			)
		);
		add_settings_field(
			$option,
			$label,
			array( $this, 'render_text' ),
			$page,
			self::SECTION,
			array(
				'label_for'   => $option,
				'input'       => $input,
				'placeholder' => $placeholder,
			)
		);
	}

	/**
	 * Sanitizes an email address; an invalid one becomes empty (the default is used).
	 *
	 * @param mixed $value The submitted value.
	 */
	public static function sanitize_email( mixed $value ): string {
		return is_string( $value ) ? sanitize_email( $value ) : '';
	}

	/**
	 * Sanitizes a one-line text.
	 *
	 * @param mixed $value The submitted value.
	 */
	public static function sanitize_text( mixed $value ): string {
		return is_string( $value ) ? mb_substr( sanitize_text_field( $value ), 0, 200 ) : '';
	}

	/**
	 * The admin name of an email.
	 *
	 * @param Email_Type $type The email.
	 */
	private static function label( Email_Type $type ): string {
		return match ( $type ) {
			Email_Type::Order_Created    => __( 'Order created', 'skaut-dance-events' ),
			Email_Type::Payment_Reminder => __( 'Payment reminder', 'skaut-dance-events' ),
			Email_Type::Overdue          => __( 'Payment overdue', 'skaut-dance-events' ),
			Email_Type::Cancelled        => __( 'Order cancelled', 'skaut-dance-events' ),
			Email_Type::Paid             => __( 'Payment received', 'skaut-dance-events' ),
		};
	}
}

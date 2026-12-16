<?php
/**
 * Contains the Email_Templates class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Application\Email\Email_Type;

/**
 * Subjects and bodies of the customer emails: translatable defaults the admin can override per site (ADR-0027).
 */
final class Email_Templates {

	public const SENDER_NAME_OPTION = 'skaut_dance_events_email_sender_name';

	public const SENDER_EMAIL_OPTION = 'skaut_dance_events_email_sender_email';

	public const PLACEHOLDERS = array( '{first_name}', '{last_name}', '{event}', '{variable_symbol}', '{amount}', '{due_date}', '{site}', '{payment_details}', '{order_link}' );

	/**
	 * The option holding a custom subject or body.
	 *
	 * @param Email_Type $type The email.
	 * @param string     $part `subject` or `body`.
	 */
	public static function option( Email_Type $type, string $part ): string {
		return 'skaut_dance_events_email_' . $type->value . '_' . $part;
	}

	/**
	 * The subject: the custom one, else the default.
	 *
	 * @param Email_Type $type The email.
	 */
	public function subject( Email_Type $type ): string {
		return $this->custom( $type, 'subject' ) ?? self::defaults( $type )[0];
	}

	/**
	 * The body with placeholders: the custom one, else the default.
	 *
	 * @param Email_Type $type The email.
	 */
	public function body( Email_Type $type ): string {
		return $this->custom( $type, 'body' ) ?? self::defaults( $type )[1];
	}

	/**
	 * The translatable default subject and body.
	 *
	 * @param Email_Type $type The email.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function defaults( Email_Type $type ): array {
		return match ( $type ) {
			Email_Type::Order_Created    => array(
				__( 'Order {variable_symbol} – {event}', 'skaut-dance-events' ),
				__( "Hello {first_name},\n\nthank you for your order for {event}. Please pay {amount} by {due_date}.\n\n{payment_details}\n\nYour tickets are held for you until the payment deadline.\n\n{order_link}\n\n{site}", 'skaut-dance-events' ),
			),
			Email_Type::Payment_Reminder => array(
				__( 'Payment reminder – {event}', 'skaut-dance-events' ),
				__( "Hello {first_name},\n\nwe have not received the payment of {amount} for order {variable_symbol} yet. Please pay by {due_date}.\n\n{payment_details}\n\n{order_link}\n\n{site}", 'skaut-dance-events' ),
			),
			Email_Type::Overdue          => array(
				__( 'Payment overdue – {event}', 'skaut-dance-events' ),
				__( "Hello {first_name},\n\nthe payment deadline of order {variable_symbol} has passed. Please pay {amount} within 24 hours, otherwise the order will be cancelled and the tickets released.\n\n{payment_details}\n\n{order_link}\n\n{site}", 'skaut-dance-events' ),
			),
			Email_Type::Cancelled        => array(
				__( 'Order cancelled – {event}', 'skaut-dance-events' ),
				__( "Hello {first_name},\n\norder {variable_symbol} for {event} has been cancelled and its tickets released. If you have already paid, please contact us.\n\n{site}", 'skaut-dance-events' ),
			),
			Email_Type::Paid             => array(
				__( 'Payment received – {event}', 'skaut-dance-events' ),
				__( "Hello {first_name},\n\nwe have received your payment for order {variable_symbol}. Your order for {event} is confirmed.\n\n{order_link}\n\n{site}", 'skaut-dance-events' ),
			),
		};
	}

	/**
	 * Replaces the placeholders in a text; unknown ones stay.
	 *
	 * @param string                $text   The text.
	 * @param array<string, string> $values The values by placeholder, e.g. `{event}`.
	 */
	public static function fill( string $text, array $values ): string {
		return strtr( $text, $values );
	}

	/**
	 * The sender name: the setting, else the site name.
	 */
	public function sender_name(): string {
		$name = get_option( self::SENDER_NAME_OPTION, '' );

		return is_string( $name ) && '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The sender address: the setting, else the site admin email.
	 */
	public function sender_email(): string {
		$email = get_option( self::SENDER_EMAIL_OPTION, '' );

		return is_string( $email ) && is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * A custom subject or body, or null.
	 *
	 * @param Email_Type $type The email.
	 * @param string     $part `subject` or `body`.
	 */
	private function custom( Email_Type $type, string $part ): ?string {
		$value = get_option( self::option( $type, $part ), '' );

		return is_string( $value ) && '' !== trim( $value ) ? $value : null;
	}
}

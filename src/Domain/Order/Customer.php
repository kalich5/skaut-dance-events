<?php
/**
 * Contains the Customer class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Order;

/**
 * The buyer of a guest order (requirement 06): validated, trimmed contact data.
 */
final class Customer {

	public const MAX_NAME = 100;

	/**
	 * Constructs the customer.
	 *
	 * @param string $first_name The first name.
	 * @param string $last_name  The last name.
	 * @param string $email      The email address.
	 * @param string $phone      The phone number.
	 *
	 * @throws Invalid_Order If a field is missing or malformed.
	 */
	public function __construct(
		public readonly string $first_name,
		public readonly string $last_name,
		public readonly string $email,
		public readonly string $phone
	) {
		self::name( 'first_name', $first_name, true );
		self::name( 'last_name', $last_name, true );

		if ( '' === $email ) {
			throw new Invalid_Order( 'email', 'required' );
		}

		if ( strlen( $email ) > 254 || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			throw new Invalid_Order( 'email', 'invalid' );
		}

		if ( '' === $phone ) {
			throw new Invalid_Order( 'phone', 'required' );
		}

		if ( 1 !== preg_match( '/^\+?[0-9 ]{6,20}$/', $phone ) ) {
			throw new Invalid_Order( 'phone', 'invalid' );
		}
	}

	/**
	 * Checks a name: no more than 100 characters, and present when required.
	 *
	 * @param string $field    The field.
	 * @param string $value    The value.
	 * @param bool   $required Whether it must not be empty.
	 *
	 * @throws Invalid_Order If it is missing or too long.
	 */
	private static function name( string $field, string $value, bool $required ): void {
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A field name for code, never printed.
		if ( $required && '' === $value ) {
			throw new Invalid_Order( $field, 'required' );
		}

		if ( mb_strlen( $value ) > self::MAX_NAME ) {
			throw new Invalid_Order( $field, 'too_long' );
		}
		// phpcs:enable
	}
}

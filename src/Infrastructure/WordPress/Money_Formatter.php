<?php
/**
 * Contains the Money_Formatter class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use SkautDance\Events\Domain\Money\Money;

/**
 * Formats money for people in the site locale, without going through a float.
 */
final class Money_Formatter {

	/**
	 * An amount with the site's separators and the currency code, e.g. "2 500,00 CZK".
	 *
	 * @param Money $money The amount.
	 */
	public static function format( Money $money ): string {
		global $wp_locale;

		[ $major, $minor ] = array_pad( explode( '.', $money->to_decimal() ), 2, '' );
		$decimal           = $wp_locale instanceof \WP_Locale ? $wp_locale->number_format['decimal_point'] : '.';

		return number_format_i18n( (int) $major ) . ( '' === $minor ? '' : $decimal . $minor ) . ' ' . $money->currency()->code();
	}
}

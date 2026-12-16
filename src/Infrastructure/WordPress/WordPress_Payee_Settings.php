<?php
/**
 * Contains the WordPress_Payee_Settings class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Infrastructure\WordPress;

use DateTimeZone;
use SkautDance\Events\Application\Payment\Payee_Settings;
use SkautDance\Events\Domain\Payment\Bank_Account;
use SkautDance\Events\Domain\Payment\Invalid_Bank_Account;

/**
 * The payee of the current site from its options (ADR-0026); read on each call, so switching sites works.
 */
final class WordPress_Payee_Settings implements Payee_Settings {

	public const ACCOUNT_OPTION = 'skaut_dance_events_bank_account';

	public const HOLDER_OPTION = 'skaut_dance_events_account_holder';

	/**
	 * The bank account, or null when none is configured (or it is invalid).
	 */
	public function account(): ?Bank_Account {
		$value = get_option( self::ACCOUNT_OPTION, '' );

		try {
			return is_string( $value ) && '' !== $value ? Bank_Account::parse( $value ) : null;
		} catch ( Invalid_Bank_Account ) {
			return null;
		}
	}

	/**
	 * The account holder shown to customers; may be empty.
	 */
	public function holder(): string {
		$value = get_option( self::HOLDER_OPTION, '' );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * The site timezone.
	 */
	public function timezone(): DateTimeZone {
		return wp_timezone();
	}
}

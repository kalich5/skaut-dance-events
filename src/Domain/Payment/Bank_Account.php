<?php
/**
 * Contains the Bank_Account class.
 *
 * @package skaut-dance-events
 */

declare( strict_types = 1 );

namespace SkautDance\Events\Domain\Payment;

/**
 * A Czech bank account `[prefix-]number/bank` with its IBAN (ADR-0026).
 */
final class Bank_Account {

	private const PREFIX_WEIGHTS = array( 10, 5, 8, 4, 2, 1 );

	private const NUMBER_WEIGHTS = array( 6, 3, 7, 9, 10, 5, 8, 4, 2, 1 );

	/**
	 * Constructs the account from validated parts.
	 *
	 * @param string $prefix The prefix, 6 digits.
	 * @param string $number The number, 10 digits.
	 * @param string $bank   The bank code, 4 digits.
	 */
	private function __construct( private readonly string $prefix, private readonly string $number, private readonly string $bank ) {}

	/**
	 * Parses a national account number such as `19-2000145399/0800`.
	 *
	 * @param string $text The account.
	 *
	 * @throws Invalid_Bank_Account If the format or a mod-11 check fails.
	 */
	public static function parse( string $text ): self {
		if ( 1 !== preg_match( '#^(?:(\d{1,6})-)?(\d{2,10})/(\d{4})$#', str_replace( ' ', '', $text ), $parts ) ) {
			throw new Invalid_Bank_Account( 'Invalid bank account format.' );
		}

		$prefix = str_pad( $parts[1], 6, '0', STR_PAD_LEFT );
		$number = str_pad( $parts[2], 10, '0', STR_PAD_LEFT );

		if ( ! self::checks( $prefix, self::PREFIX_WEIGHTS ) || ! self::checks( $number, self::NUMBER_WEIGHTS ) || strlen( trim( $number, '0' ) ) < 2 ) {
			throw new Invalid_Bank_Account( 'Invalid bank account checksum.' );
		}

		return new self( $prefix, $number, $parts[3] );
	}

	/**
	 * The IBAN, e.g. `CZ6508000000192000145399`.
	 */
	public function iban(): string {
		$bban = $this->bank . $this->prefix . $this->number;
		// C = 12, Z = 35; check digits per ISO 13616 (mod 97 in chunks, no floats).
		$remainder = 0;

		foreach ( str_split( $bban . '123500', 7 ) as $chunk ) {
			$remainder = (int) ( $remainder . $chunk ) % 97;
		}

		return sprintf( 'CZ%02d%s', 98 - $remainder, $bban );
	}

	/**
	 * The national format without leading zeros, e.g. `19-2000145399/0800`.
	 */
	public function __toString(): string {
		$prefix = ltrim( $this->prefix, '0' );

		return ( '' === $prefix ? '' : $prefix . '-' ) . ltrim( $this->number, '0' ) . '/' . $this->bank;
	}

	/**
	 * Whether the weighted digit sum is divisible by 11.
	 *
	 * @param string    $digits  The digits.
	 * @param list<int> $weights The weights.
	 */
	private static function checks( string $digits, array $weights ): bool {
		$sum = 0;

		foreach ( $weights as $index => $weight ) {
			$sum += (int) $digits[ $index ] * $weight;
		}

		return 0 === $sum % 11;
	}
}
